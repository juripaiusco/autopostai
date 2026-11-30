"""Client Brevo (creazione + invio campagna email).

Porting di `services/brevo.py` di v1. Brevo puo' inviare a piu' liste (listIds e'
un array). Come per Mailchimp, l'HTML arriva gia' assemblato dalla strategia
`publishing/newsletter.py`.
"""

from __future__ import annotations

from publisher import config
from publisher.integrations import http


class Brevo:
    def __init__(self, api_key: str):
        self.api_key = api_key
        self.base_url = config.BREVO_BASE_URL

    def _headers(self) -> dict:
        return {"accept": "application/json", "api-key": self.api_key, "content-type": "application/json"}

    def send(self, subject: str, html_content: str, from_name: str, from_email: str, list_ids: list[int]) -> tuple[str, str]:
        campaign = http.post(
            f"{self.base_url}/emailCampaigns",
            headers=self._headers(),
            json={
                "sender": {"name": from_name, "email": from_email},
                "name": subject,
                "subject": subject,
                "htmlContent": html_content,
                "replyTo": from_email,
                "recipients": {"listIds": list_ids},
                "inlineImageActivation": False,
                "mirrorActive": True,
            },
        )
        campaign.raise_for_status()
        post_id = campaign.json().get("id")
        post_url = campaign.json().get("url")

        http.post(f"{self.base_url}/emailCampaigns/{post_id}/sendNow", headers=self._headers()).raise_for_status()

        return post_id, post_url

    def share_link(self, post_id: str) -> str | None:
        """URL pubblico d'archivio della campagna (usato dal task_complete)."""
        resp = http.get(f"{self.base_url}/emailCampaigns/{post_id}", headers=self._headers())
        resp.raise_for_status()
        return resp.json().get("shareLink")

    # --- Insights (statistiche campagna, iscritti lista) ----------------------
    # Nota: Brevo accetta le chiamate solo dagli IP autorizzati nel pannello
    # (Security > Authorised IPs): dal server del worker funziona come l'invio.
    def campaign_stats(self, campaign_id: str) -> dict:
        resp = http.get(
            f"{self.base_url}/emailCampaigns/{campaign_id}",
            params={"statistics": "globalStats"},
            headers=self._headers(),
        )
        resp.raise_for_status()
        return (resp.json().get("statistics") or {}).get("globalStats") or {}

    def list_subscribers(self, list_id: str) -> int | None:
        resp = http.get(f"{self.base_url}/contacts/lists/{list_id}", headers=self._headers())
        resp.raise_for_status()
        data = resp.json()
        return data.get("uniqueSubscribers", data.get("totalSubscribers"))
