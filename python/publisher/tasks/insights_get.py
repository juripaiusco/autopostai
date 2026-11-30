"""Task: legge gli insights dei post pubblicati (social, campagne newsletter, WordPress/GA4).

Sotto-piano F (dashboard fase 2). A ogni giro legge al massimo
INSIGHTS_BATCH_SIZE coppie post/canale scelte da InsightRepository.due (mai lette
prima, poi le piu' vecchie), con letture via via piu' rade con l'eta' del post e
un'ultima lettura dopo INSIGHTS_FINAL_AFTER_DAYS (final=1, poi basta). Salva i
valori lifetime nel "set comune" (publisher/insights/base.py METRICS).

Una lettura fallita (token scaduto, post rimosso dal canale, metrica non
disponibile) non blocca le altre: si registra solo l'ora del tentativo, cosi' il
canale torna in coda col ritmo normale.
"""

from __future__ import annotations

import logging
from datetime import datetime, timedelta

from sqlalchemy.engine import Connection

from publisher import config
from publisher.db.repositories import InsightRepository
from publisher.insights import FETCHERS

log = logging.getLogger(__name__)


def run(conn: Connection) -> None:
    now_dt = datetime.now(config.LOCAL_TIMEZONE).replace(tzinfo=None)
    now = now_dt.strftime("%Y-%m-%d %H:%M:%S")
    final_before = now_dt - timedelta(days=config.INSIGHTS_FINAL_AFTER_DAYS)

    repo = InsightRepository(conn)
    due = repo.due(now_dt, config.INSIGHTS_BATCH_SIZE)
    if not due:
        log.info("insights_get: nessun post da leggere")
        return

    ok = failed = 0
    for row in due:
        fetcher = FETCHERS[row["channel"]](row, row["remote_id"])
        final = _as_datetime(row["published_at"]) <= final_before
        try:
            metrics = fetcher.simulate() if config.DRY_RUN else fetcher.fetch()
            ok += 1
        except Exception as e:  # noqa: BLE001 — un canale non deve bloccare gli altri
            log.warning("insights_get: post %s canale '%s' non letto: %s", row["id"], row["channel"], _short(e))
            metrics = None
            failed += 1
        repo.save(row["id"], row["channel"], metrics, final, now)

    log.info("insights_get: %d letture riuscite, %d fallite", ok, failed)


def _as_datetime(value) -> datetime:
    if isinstance(value, datetime):
        return value.replace(tzinfo=None)
    return datetime.strptime(str(value), "%Y-%m-%d %H:%M:%S")


def _short(e: Exception) -> str:
    # Mai l'URL completo nei log: per LinkedIn contiene l'URN, per Meta il token
    # non c'e' (header), ma il messaggio di requests resta lungo. Basta la causa.
    return f"{type(e).__name__}: {str(e)[:160]}"
