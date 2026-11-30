"""Report delle campagne newsletter Mailchimp/Brevo nel set comune.

Stessa lettura della newsletter SMTP: visualizzazioni = aperture uniche (una
per destinatario), raggiunti = email consegnate, click = persone che hanno
cliccato. Reazioni, commenti, condivisioni, salvataggi: non esistono (None).
Campi verificati sul report Mailchimp reale il 30/11/2026; Brevo da
documentazione (verifica in beta: in locale l'IP non e' autorizzato).

Aperture: includono quelle automatiche di Apple Mail Privacy, come nei pannelli
dei provider. Mailchimp le espone anche escluse (`proxy_excluded_unique_opens`):
non usate per restare confrontabili con Brevo e SMTP.
"""

from __future__ import annotations

from publisher.domain.channels import Channels
from publisher.insights.base import InsightsFetcher, empty
from publisher.integrations.brevo import Brevo
from publisher.integrations.mailchimp import Mailchimp


class NewsletterInsightsFetcher(InsightsFetcher):
    key = "newsletter"

    def fetch(self) -> dict:
        entry = Channels.parse(self.post["channels"]).entry("newsletter")
        provider = entry.resolve_newsletter_provider(self.post) if entry else None
        if provider == "mailchimp":
            client = Mailchimp(self.post["nl_mailchimp_api"], self.post["nl_mailchimp_datacenter"])
            return parse_mailchimp(client.campaign_report(self.remote_post_id))
        if provider == "brevo":
            return parse_brevo(Brevo(self.post["nl_brevo_api"]).campaign_stats(self.remote_post_id))
        raise RuntimeError(f"provider newsletter non gestito: {provider}")

    def simulate(self) -> dict:
        seed = int(self.post["id"]) % 97 + 1
        metrics = empty()
        metrics.update(views=seed * 5, reach=seed * 20, clicks=seed // 3)
        return metrics


def _int(value) -> int | None:
    return int(value) if isinstance(value, (int, float)) else None


def parse_mailchimp(report: dict) -> dict:
    """`GET /reports/{id}?fields=emails_sent,bounces,opens,clicks`."""
    metrics = empty()
    sent = _int(report.get("emails_sent"))
    bounces = report.get("bounces") or {}
    if sent is not None:
        lost = (_int(bounces.get("hard_bounces")) or 0) + (_int(bounces.get("soft_bounces")) or 0)
        metrics["reach"] = max(0, sent - lost)
    metrics["views"] = _int((report.get("opens") or {}).get("unique_opens"))
    metrics["clicks"] = _int((report.get("clicks") or {}).get("unique_subscriber_clicks"))
    return metrics


def parse_brevo(stats: dict) -> dict:
    """`statistics.globalStats` di `GET /emailCampaigns/{id}?statistics=globalStats`."""
    metrics = empty()
    metrics["views"] = _int(stats.get("uniqueViews"))
    metrics["reach"] = _int(stats.get("delivered"))
    # «clickers» = persone che hanno cliccato; uniqueClicks come ripiego.
    metrics["clicks"] = _int(stats.get("clickers", stats.get("uniqueClicks")))
    return metrics
