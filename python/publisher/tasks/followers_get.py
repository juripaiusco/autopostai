"""Task: follower giornalieri di ogni account su Facebook, Instagram, LinkedIn.

Sotto-piano F (dashboard fase 2). Una lettura riuscita al giorno per coppia
account/canale, salvata in follower_snapshots. Si legge un canale solo se e'
attivo sull'account (users.channels.<canale>.on) e ha la connessione:
meta_page_id per Facebook/Instagram, token + company id per LinkedIn,
chiave + lista predefinita per la newsletter Mailchimp/Brevo (iscritti).

Lettura fallita -> riga del giorno con followers NULL, riprovata dopo
FOLLOWERS_RETRY_MINUTES (non a ogni minuto). Al massimo FOLLOWERS_BATCH_SIZE
letture per giro.
"""

from __future__ import annotations

import json
import logging
from datetime import datetime, timedelta

from sqlalchemy.engine import Connection

from publisher import config
from publisher.db.repositories import FollowerRepository
from publisher.integrations.brevo import Brevo
from publisher.integrations.linkedin import LinkedIn
from publisher.integrations.mailchimp import Mailchimp
from publisher.integrations.meta import Meta

log = logging.getLogger(__name__)

CHANNELS = ("facebook", "instagram", "linkedin", "newsletter")


def run(conn: Connection) -> None:
    now_dt = datetime.now(config.LOCAL_TIMEZONE).replace(tzinfo=None)
    now = now_dt.strftime("%Y-%m-%d %H:%M:%S")
    day = now_dt.strftime("%Y-%m-%d")
    retry_before = now_dt - timedelta(minutes=config.FOLLOWERS_RETRY_MINUTES)

    repo = FollowerRepository(conn)
    done = repo.today(day)
    due = [
        (account, channel)
        for account in repo.accounts()
        for channel in connected_channels(account)
        if _is_due(done.get((account["user_id"], channel)), retry_before)
    ][: config.FOLLOWERS_BATCH_SIZE]

    if not due:
        log.info("followers_get: nessun account da leggere")
        return

    ok = failed = 0
    for account, channel in due:
        try:
            followers = _simulate(account, channel) if config.DRY_RUN else fetch(account, channel)
            if followers is None:
                raise RuntimeError("valore follower assente nella risposta")
            ok += 1
        except Exception as e:  # noqa: BLE001 — un account non deve bloccare gli altri
            log.warning(
                "followers_get: account %s canale '%s' non letto: %s",
                account["user_id"], channel, f"{type(e).__name__}: {str(e)[:160]}",
            )
            followers = None
            failed += 1
        repo.save(account["user_id"], channel, day, followers, now)

    log.info("followers_get: %d letture riuscite, %d fallite", ok, failed)


def connected_channels(account: dict) -> list[str]:
    raw = account.get("channels")
    channels = json.loads(raw) if isinstance(raw, str) else (raw or {})
    out = []
    for ch in CHANNELS:
        on = (channels.get(ch) or {}).get("on")
        if on not in (True, 1, "1", "true"):
            continue
        if ch in ("facebook", "instagram") and not account.get("meta_page_id"):
            continue
        if ch == "linkedin" and not (account.get("linkedin_token") and account.get("linkedin_company_id")):
            continue
        # Newsletter: solo Mailchimp/Brevo (iscritti della lista predefinita);
        # per l'SMTP i «follower» sono i contatti FaPer3, li conta Laravel.
        if ch == "newsletter" and newsletter_provider(account) is None:
            continue
        out.append(ch)
    return out


def newsletter_provider(account: dict) -> str | None:
    """Provider dell'account con chiave e una lista da leggere, stessa precedenza
    di Settings::newsletterProvider() (Mailchimp > Brevo > SMTP). None per SMTP o
    configurazione incompleta."""
    if account.get("nl_mailchimp_api"):
        return "mailchimp" if newsletter_list(account, "mailchimp") else None
    if account.get("nl_brevo_api"):
        return "brevo" if newsletter_list(account, "brevo") else None
    return None


def newsletter_list(account: dict, provider: str) -> str | None:
    """Lista predefinita dei settings; se manca (la lista si sceglie per post, es.
    Brevo al 30/11) quella dell'ultima newsletter inviata dall'account."""
    default = account.get("nl_mailchimp_list_id" if provider == "mailchimp" else "nl_brevo_list_id")
    return default or account.get("nl_last_list_id") or None


def fetch(account: dict, channel: str) -> int | None:
    if channel == "newsletter":
        provider = newsletter_provider(account)
        if provider == "mailchimp":
            client = Mailchimp(account["nl_mailchimp_api"], account["nl_mailchimp_datacenter"])
            return client.list_members(newsletter_list(account, "mailchimp"))
        return Brevo(account["nl_brevo_api"]).list_subscribers(newsletter_list(account, "brevo"))
    if channel == "linkedin":
        return LinkedIn(token=account["linkedin_token"], company_id=account["linkedin_company_id"]).followers()
    meta = Meta(page_id=account["meta_page_id"], user_access_token=config.META_USER_ACCESS_TOKEN)
    return meta.fb_followers() if channel == "facebook" else meta.ig_followers()


def _is_due(today_row, retry_before: datetime) -> bool:
    if today_row is None:
        return True
    followers, updated_at = today_row
    return followers is None and updated_at is not None and updated_at <= retry_before


def _simulate(account: dict, channel: str) -> int:
    return 1000 + int(account["user_id"]) * 10 + CHANNELS.index(channel)
