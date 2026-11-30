"""DRY_RUN di insights_get sul DB di sviluppo, dentro una transazione annullata.

Copre la scelta delle coppie post/canale da leggere (mai letti, ritmo per eta',
ultima lettura con final=1, post fuori finestra ignorati) e l'upsert.
"""

import json
import uuid
from datetime import datetime, timedelta

import pytest
from sqlalchemy import text

from publisher import config
from publisher.db.engine import get_engine
from publisher.db.repositories import InsightRepository
from publisher.tasks import insights_get


def _seed_post(conn, user_id, published_at, channels):
    return conn.execute(
        text(
            """
            INSERT INTO posts
                (user_id, created_by_user_id, title, ai_content, channels,
                 preview, published, published_at, task_complete, created_at, updated_at)
            VALUES (:uid, :uid, 'Test insights', 'contenuto', :channels, 0, 1, :published_at, 1, NOW(), NOW())
            """
        ),
        {"uid": user_id, "channels": json.dumps(channels), "published_at": published_at},
    ).lastrowid


def _rows(conn, post_id):
    return {
        r["channel"]: dict(r)
        for r in conn.execute(
            text("SELECT channel, views, saves, fetched_at, final FROM post_insights WHERE post_id = :p"),
            {"p": post_id},
        ).mappings()
    }


@pytest.fixture
def conn():
    engine = get_engine()
    c = engine.connect()
    trans = c.begin()
    try:
        # Isola il test dai post gia' presenti nel DB dev: li sposta fuori finestra.
        c.execute(text("UPDATE posts SET published_at = '2000-01-01 00:00:00' WHERE published_at IS NOT NULL"))
        yield c
    finally:
        trans.rollback()
        c.close()


def _user(conn):
    user_id = conn.execute(text("SELECT user_id FROM settings LIMIT 1")).scalar()
    assert user_id is not None, "serve almeno un account con settings nel DB dev"
    return user_id


def _fmt(dt):
    return dt.strftime("%Y-%m-%d %H:%M:%S")


@pytest.mark.skipif(not config.DRY_RUN, reason="richiede PUBLISHER_DRY_RUN=1")
def test_reads_new_posts_then_waits_for_the_next_slot(conn):
    now = datetime.now(config.LOCAL_TIMEZONE).replace(tzinfo=None)
    post_id = _seed_post(
        conn,
        _user(conn),
        _fmt(now - timedelta(hours=3)),
        {
            "facebook": {"on": True, "id": f"dry-{uuid.uuid4()}"},
            "instagram": {"on": True, "id": None},  # mai uscito: non si legge
            "linkedin": {"on": True, "id": "urn:li:share:1"},
            "wordpress": {"on": True, "id": 5},  # senza proprieta' GA4: non si legge
        },
    )

    insights_get.run(conn)
    rows = _rows(conn, post_id)
    assert set(rows) == {"facebook", "linkedin"}
    assert rows["facebook"]["views"] > 0 and rows["facebook"]["saves"] is None
    assert rows["facebook"]["final"] == 0

    # Appena letto: per un post di 3 ore il prossimo giro e' tra 6 ore.
    assert all(r["id"] != post_id for r in InsightRepository(conn).due(now, 100))

    # Ultima lettura di 7 ore fa -> torna da leggere.
    conn.execute(
        text("UPDATE post_insights SET fetched_at = :t WHERE post_id = :p"),
        {"t": _fmt(now - timedelta(hours=7)), "p": post_id},
    )
    assert {r["channel"] for r in InsightRepository(conn).due(now, 100) if r["id"] == post_id} == {
        "facebook",
        "linkedin",
    }


@pytest.mark.skipif(not config.DRY_RUN, reason="richiede PUBLISHER_DRY_RUN=1")
def test_old_post_gets_a_final_read_and_then_stops(conn):
    now = datetime.now(config.LOCAL_TIMEZONE).replace(tzinfo=None)
    user_id = _user(conn)
    old = _seed_post(conn, user_id, _fmt(now - timedelta(days=40)), {"facebook": {"on": True, "id": "dry-old"}})
    too_old = _seed_post(conn, user_id, _fmt(now - timedelta(days=200)), {"facebook": {"on": True, "id": "dry-x"}})

    insights_get.run(conn)
    assert _rows(conn, old)["facebook"]["final"] == 1
    assert _rows(conn, too_old) == {}  # oltre INSIGHTS_BACKFILL_DAYS: mai letto

    due_ids = {r["id"] for r in InsightRepository(conn).due(now, 100)}
    assert old not in due_ids


@pytest.mark.skipif(not config.DRY_RUN, reason="richiede PUBLISHER_DRY_RUN=1")
def test_failed_read_keeps_previous_values(conn):
    now = datetime.now(config.LOCAL_TIMEZONE).replace(tzinfo=None)
    post_id = _seed_post(conn, _user(conn), _fmt(now - timedelta(days=2)), {"facebook": {"on": True, "id": "dry-f"}})
    repo = InsightRepository(conn)

    repo.save(post_id, "facebook", {"views": 50, "reach": 40}, False, _fmt(now - timedelta(days=1)))
    repo.save(post_id, "facebook", None, False, _fmt(now))

    row = _rows(conn, post_id)["facebook"]
    assert row["views"] == 50
    assert _fmt(row["fetched_at"]) == _fmt(now)


@pytest.mark.skipif(not config.DRY_RUN, reason="richiede PUBLISHER_DRY_RUN=1")
def test_reads_newsletter_campaigns_but_not_smtp(conn):
    now = datetime.now(config.LOCAL_TIMEZONE).replace(tzinfo=None)
    user_id = _user(conn)
    campaign = _seed_post(conn, user_id, _fmt(now - timedelta(hours=3)),
                          {"newsletter": {"on": True, "id": "58caef8205", "provider": "mailchimp"}})
    smtp = _seed_post(conn, user_id, _fmt(now - timedelta(hours=3)),
                      {"newsletter": {"on": True, "id": "smtp-1", "provider": "smtp_custom"}})

    due = {(r["id"], r["channel"]) for r in InsightRepository(conn).due(now, 100)}
    assert (campaign, "newsletter") in due
    assert (smtp, "newsletter") not in due

    insights_get.run(conn)
    row = _rows(conn, campaign)["newsletter"]
    assert row["views"] > 0 and row["saves"] is None


@pytest.mark.skipif(not config.DRY_RUN, reason="richiede PUBLISHER_DRY_RUN=1")
def test_reads_wordpress_only_with_ga4_property_and_service_account(conn, monkeypatch):
    now = datetime.now(config.LOCAL_TIMEZONE).replace(tzinfo=None)
    user_id = _user(conn)
    post_id = _seed_post(conn, user_id, _fmt(now - timedelta(hours=3)),
                         {"wordpress": {"on": True, "id": 4660, "url": "https://www.example.it/articolo/"}})

    def due_channels():
        return {r["channel"] for r in InsightRepository(conn).due(now, 100) if r["id"] == post_id}

    monkeypatch.setattr(config, "GA4_SERVICE_ACCOUNT_FILE", "/app/secrets/ga4-key.json")
    conn.execute(text("UPDATE settings SET ga4_property_id = NULL WHERE user_id = :u"), {"u": user_id})
    assert due_channels() == set()  # account senza proprieta' GA4

    conn.execute(text("UPDATE settings SET ga4_property_id = '386884164' WHERE user_id = :u"), {"u": user_id})
    assert due_channels() == {"wordpress"}

    monkeypatch.setattr(config, "GA4_SERVICE_ACCOUNT_FILE", None)
    assert due_channels() == set()  # service account non configurato sul server

    monkeypatch.setattr(config, "GA4_SERVICE_ACCOUNT_FILE", "/app/secrets/ga4-key.json")
    insights_get.run(conn)
    row = _rows(conn, post_id)["wordpress"]
    assert row["views"] > 0 and row["saves"] is None
