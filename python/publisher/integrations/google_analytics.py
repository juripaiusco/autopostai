"""Client Google Analytics 4 Data API (insights degli articoli WordPress).

Autenticazione con il service account FaPer3 (config.GA4_SERVICE_ACCOUNT_FILE):
il cliente lo aggiunge come Visualizzatore della propria proprieta' GA4. Il token
(1 ora) e' tenuto in memoria per il giro del worker e rinnovato quando scade.
"""

from __future__ import annotations

from publisher import config
from publisher.integrations import http

SCOPE = "https://www.googleapis.com/auth/analytics.readonly"
# Ordine delle metriche nella risposta = ordine della richiesta (parse_ga4).
PAGE_METRICS = ("screenPageViews", "totalUsers")

_credentials = None


def _token() -> str:
    global _credentials
    if not config.GA4_SERVICE_ACCOUNT_FILE:
        raise RuntimeError("GA4_SERVICE_ACCOUNT_FILE non configurato")
    from google.auth.transport.requests import Request
    from google.oauth2 import service_account

    if _credentials is None:
        _credentials = service_account.Credentials.from_service_account_file(
            config.GA4_SERVICE_ACCOUNT_FILE, scopes=[SCOPE]
        )
    if not _credentials.valid:
        _credentials.refresh(Request())
    return _credentials.token


class GoogleAnalytics:
    def __init__(self, property_id: str):
        self.property_id = str(property_id).strip()

    def page_report(self, host: str, paths: list[str], start_date: str) -> dict:
        """Totali della pagina (tutte le varianti di `paths` su `host`) da `start_date` a oggi.

        Il filtro sul dominio serve perche' la proprieta' del cliente puo' misurare
        anche altri siti; le varianti del percorso coprono lo slash finale.
        """
        resp = http.post(
            f"{config.GA4_DATA_API_URL}/properties/{self.property_id}:runReport",
            headers={"Authorization": f"Bearer {_token()}", "Content-Type": "application/json"},
            json={
                "dateRanges": [{"startDate": start_date, "endDate": "today"}],
                "metrics": [{"name": m} for m in PAGE_METRICS],
                "dimensionFilter": {
                    "andGroup": {
                        "expressions": [
                            {"filter": {"fieldName": "hostName", "stringFilter": {"matchType": "EXACT", "value": host}}},
                            {"filter": {"fieldName": "pagePath", "inListFilter": {"values": paths}}},
                        ]
                    }
                },
            },
        )
        resp.raise_for_status()
        return resp.json()
