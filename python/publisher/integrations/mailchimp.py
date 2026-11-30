"""Client Mailchimp (creazione + invio campagna).

Porting di `services/mailchimp.py` di v1, ma piu' snello: l'assemblaggio del
contenuto (template + immagine + shortcode CTA) lo fa la strategia
`publishing/newsletter.py`; qui riceviamo l'HTML gia' pronto e ci occupiamo solo
del ciclo campagna: crea -> imposta contenuto -> invia.
"""

from __future__ import annotations

import logging

from publisher import config
from publisher.integrations import http

log = logging.getLogger(__name__)


class Mailchimp:
    def __init__(self, api_key: str, datacenter: str):
        self.api_key = api_key
        self.base_url = config.MAILCHIMP_BASE_URL.replace("[DATACENTER]", datacenter or "")

    def _headers(self) -> dict:
        return {"Authorization": f"apikey {self.api_key}", "Content-Type": "application/json"}

    def send(self, subject: str, html_content: str, from_name: str, from_email: str, list_id: str) -> tuple[str, str]:
        campaign = http.post(
            f"{self.base_url}/campaigns",
            headers=self._headers(),
            json={
                "type": "regular",
                "recipients": {"list_id": list_id},
                "settings": {"subject_line": subject, "from_name": from_name, "reply_to": from_email},
            },
        )
        campaign.raise_for_status()
        post_id = campaign.json().get("id")
        post_url = campaign.json().get("archive_url")

        http.put(
            f"{self.base_url}/campaigns/{post_id}/content",
            headers=self._headers(),
            json={"html": html_content},
        ).raise_for_status()

        http.post(f"{self.base_url}/campaigns/{post_id}/actions/send", headers=self._headers()).raise_for_status()

        return post_id, post_url

    # --- Insights (report campagna, iscritti lista) -----------------------
    def campaign_report(self, campaign_id: str) -> dict:
        resp = http.get(
            f"{self.base_url}/reports/{campaign_id}",
            params={"fields": "emails_sent,bounces,opens,clicks"},
            headers=self._headers(),
        )
        resp.raise_for_status()
        return resp.json()

    def list_members(self, list_id: str) -> int | None:
        resp = http.get(f"{self.base_url}/lists/{list_id}", params={"fields": "stats.member_count"}, headers=self._headers())
        resp.raise_for_status()
        return (resp.json().get("stats") or {}).get("member_count")

    def delete(self, post_id: str) -> str | None:
        resp = http.delete(f"{self.base_url}/campaigns/{post_id}", headers=self._headers())
        if resp.status_code == 404:
            log.warning("mailchimp delete: campagna %s gia' rimossa (HTTP 404)", post_id)
            return post_id
        resp.raise_for_status()
        return post_id
