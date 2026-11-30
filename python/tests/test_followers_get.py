"""followers_get: quali canali si leggono, quando si riprova, giro DRY_RUN sul DB dev."""

import json
from datetime import datetime, timedelta

import pytest
from sqlalchemy import text

from publisher import config
from publisher.db.engine import get_engine
from publisher.tasks import followers_get
from publisher.tasks.followers_get import _is_due, connected_channels, newsletter_list, newsletter_provider


def _account(**kw):
    base = {
        "user_id": 1,
        "channels": json.dumps(
            {
                "facebook": {"on": True},
                "instagram": {"on": "1"},
                "linkedin": {"on": True},
                "wordpress": {"on": True},
            }
        ),
        "meta_page_id": "123",
        "linkedin_token": "tok",
        "linkedin_company_id": "456",
    }
    return {**base, **kw}


def test_connected_channels_need_on_and_connection():
    assert connected_channels(_account()) == ["facebook", "instagram", "linkedin"]
    assert connected_channels(_account(meta_page_id=None)) == ["linkedin"]
    assert connected_channels(_account(linkedin_token=None)) == ["facebook", "instagram"]
    assert connected_channels(_account(channels=json.dumps({"facebook": {"on": None}}))) == []
    assert connected_channels(_account(channels=None)) == []


def test_is_due_once_a_day_and_retry_after_failure():
    now = datetime(2026, 11, 30, 12, 0)
    retry_before = now - timedelta(minutes=60)
    assert _is_due(None, retry_before)  # mai letto oggi
    assert not _is_due((1500, now - timedelta(hours=5)), retry_before)  # letto oggi
    assert not _is_due((None, now - timedelta(minutes=10)), retry_before)  # fallito da poco
    assert _is_due((None, now - timedelta(minutes=61)), retry_before)  # fallito da oltre un'ora


@pytest.mark.skipif(not config.DRY_RUN, reason="richiede PUBLISHER_DRY_RUN=1")
def test_dry_run_writes_one_snapshot_per_day():
    engine = get_engine()
    conn = engine.connect()
    trans = conn.begin()
    try:
        user_id = conn.execute(text("SELECT user_id FROM settings LIMIT 1")).scalar()
        assert user_id is not None, "serve almeno un account con settings nel DB dev"
        # Solo questo account con Facebook collegato: gli altri non devono interferire.
        conn.execute(text("UPDATE users SET channels = NULL"))
        conn.execute(
            text("UPDATE users SET channels = :c WHERE id = :u"),
            {"c": json.dumps({"facebook": {"on": True}, "instagram": {"on": None}}), "u": user_id},
        )
        conn.execute(text("UPDATE settings SET meta_page_id = 'dry-page' WHERE user_id = :u"), {"u": user_id})
        conn.execute(text("DELETE FROM follower_snapshots"))

        followers_get.run(conn)
        followers_get.run(conn)  # secondo giro: gia' letto oggi, niente doppioni

        rows = conn.execute(text("SELECT user_id, channel, followers FROM follower_snapshots")).mappings().all()
        assert [(r["user_id"], r["channel"]) for r in rows] == [(user_id, "facebook")]
        assert rows[0]["followers"] > 0
    finally:
        trans.rollback()
        conn.close()


def test_newsletter_followers_only_for_mailchimp_or_brevo_with_list():
    on = json.dumps({"newsletter": {"on": True}})
    assert connected_channels(_account(channels=on, nl_mailchimp_api="k", nl_mailchimp_list_id="L")) == ["newsletter"]
    assert connected_channels(_account(channels=on, nl_brevo_api="k", nl_brevo_list_id="3")) == ["newsletter"]
    # Lista predefinita mancante o account SMTP: niente (per l'SMTP conta Laravel i contatti).
    assert connected_channels(_account(channels=on, nl_mailchimp_api="k")) == []
    assert connected_channels(_account(channels=on)) == []
    # Precedenza come Settings::newsletterProvider(): Mailchimp prima di Brevo.
    assert newsletter_provider({"nl_mailchimp_api": "a", "nl_mailchimp_list_id": "L", "nl_brevo_api": "b", "nl_brevo_list_id": "1"}) == "mailchimp"


def test_newsletter_list_falls_back_to_the_last_one_used():
    on = json.dumps({"newsletter": {"on": True}})
    # Brevo reale al 30/11: nessuna lista nei settings, la 2 scelta sul post.
    acct = _account(channels=on, nl_brevo_api="k", nl_brevo_list_id=None, nl_last_list_id="2")
    assert connected_channels(acct) == ["newsletter"]
    assert newsletter_list(acct, "brevo") == "2"
    # La predefinita dei settings, se c'è, vince.
    assert newsletter_list(_account(nl_brevo_list_id="5", nl_last_list_id="2"), "brevo") == "5"
