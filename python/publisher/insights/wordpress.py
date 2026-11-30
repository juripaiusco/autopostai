"""Visite degli articoli WordPress da Google Analytics 4, nel set comune.

Visualizzazioni = `screenPageViews`, raggiunti = `totalUsers` (utenti unici),
dalla pubblicazione a oggi, filtrati per dominio + percorso dell'URL pubblicato
(la proprieta' GA4 del cliente puo' contenere altri siti). Reazioni, commenti,
condivisioni, salvataggi, click: non esistono (None). Formato del percorso
verificato sulla sonda del 30/11/2026 (GA4 lo registra con lo slash finale).
GA4 elabora i dati in 24-48 ore: le riletture successive li completano.
"""

from __future__ import annotations

from urllib.parse import urlsplit

from publisher.domain.channels import Channels
from publisher.insights.base import InsightsFetcher, empty
from publisher.integrations.google_analytics import GoogleAnalytics


class WordPressInsightsFetcher(InsightsFetcher):
    key = "wordpress"

    def fetch(self) -> dict:
        entry = Channels.parse(self.post["channels"]).entry("wordpress")
        url = (entry.data or {}).get("url") if entry else None
        if not url:
            raise RuntimeError("URL dell'articolo non disponibile")
        if not self.post.get("ga4_property_id"):
            raise RuntimeError("proprieta' Google Analytics non impostata")
        host, paths = page_filter(url)
        start = str(self.post["published_at"])[:10]
        return parse_ga4(GoogleAnalytics(self.post["ga4_property_id"]).page_report(host, paths, start))

    def simulate(self) -> dict:
        seed = int(self.post["id"]) % 97 + 1
        metrics = empty()
        metrics.update(views=seed * 12, reach=seed * 8)
        return metrics


def page_filter(url: str) -> tuple[str, list[str]]:
    """Dominio e varianti del percorso (con e senza slash finale) dell'URL."""
    parts = urlsplit(url)
    path = parts.path or "/"
    bare = path.rstrip("/")
    paths = ["/"] if not bare else [bare, bare + "/"]
    return (parts.hostname or "").lower(), paths


def parse_ga4(report: dict) -> dict:
    """`runReport` senza dimensioni: una riga con i totali, nessuna riga = zero visite."""
    metrics = empty()
    rows = report.get("rows") or []
    values = [v.get("value") for v in (rows[0].get("metricValues") or [])] if rows else []

    def at(i: int) -> int:
        try:
            return int(values[i])
        except (IndexError, TypeError, ValueError):
            return 0

    metrics["views"] = at(0)
    metrics["reach"] = at(1)
    return metrics
