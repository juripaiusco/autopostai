"""Client Meta Graph API (Facebook + Instagram).

Porting di `services/meta.py` di v1, stesso modello: un token utente GLOBALE
(`config.META_USER_ACCESS_TOKEN`, da python/.env — l'app Meta dell'admin condivisa
alle pagine via Business Manager) da cui si ricava il page access token per ogni
`meta_page_id` e, per Instagram, l'id del business account collegato alla pagina.

Nelle GET/DELETE il token viaggia nell'header `Authorization: Bearer`, mai in
query string: l'URL finisce nei messaggi di errore di requests (raise_for_status,
ConnectionError) e quindi nei log del worker — il token utente globale compreso.
Le POST lo passano nel body (`data=`), che non compare nei messaggi di errore.
"""

from __future__ import annotations

import json
import logging

from publisher import config
from publisher.integrations import http

log = logging.getLogger(__name__)


class Meta:
    def __init__(self, page_id: str, user_access_token: str):
        self.base_url = config.META_API_BASE_URL
        self.page_id = page_id
        self.user_access_token = user_access_token

    # --- token / account resolution --------------------------------------
    def page_access_token(self) -> str | None:
        resp = http.get(f"{self.base_url}/me/accounts", headers=_bearer(self.user_access_token))
        resp.raise_for_status()
        pages = resp.json().get("data", [])
        return next((p["access_token"] for p in pages if p["id"] == self.page_id), None)

    def instagram_account_id(self) -> str | None:
        resp = http.get(
            f"{self.base_url}/{self.page_id}",
            params={"fields": "instagram_business_account"},
            headers=_bearer(self.user_access_token),
        )
        resp.raise_for_status()
        return (resp.json().get("instagram_business_account") or {}).get("id")

    # --- Facebook ---------------------------------------------------------
    def fb_publish(self, message: str, image_urls: list[str] | None = None) -> tuple[str, str]:
        token = self.page_access_token()

        if not image_urls:
            resp = http.post(
                f"{self.base_url}/{self.page_id}/feed",
                data={"message": message, "access_token": token},
            )
        else:
            media_ids = []
            for url in image_urls:
                up = http.post(
                    f"{self.base_url}/{self.page_id}/photos",
                    data={"url": url, "published": "false", "access_token": token},
                )
                up.raise_for_status()
                media_ids.append({"media_fbid": up.json()["id"]})
            resp = http.post(
                f"{self.base_url}/{self.page_id}/feed",
                data={
                    "message": message,
                    "attached_media": json.dumps(media_ids),
                    "access_token": token,
                },
            )

        resp.raise_for_status()
        post_id = resp.json().get("post_id") or resp.json().get("id")
        return post_id, f"https://www.facebook.com/{self.page_id}/posts/{post_id}"

    def fb_update(self, post_id: str, message: str) -> bool:
        """Sostituisce il testo di un post gia' pubblicato sulla pagina (le
        immagini restano quelle originali)."""
        resp = http.post(
            f"{self.base_url}/{post_id}",
            data={"message": message, "access_token": self.page_access_token()},
        )
        resp.raise_for_status()
        return bool(resp.json().get("success"))

    def fb_delete(self, post_id: str) -> str | None:
        resp = http.delete(f"{self.base_url}/{post_id}", headers=_bearer(self.page_access_token()))
        # Post gia' tolto a mano dalla pagina: Graph risponde 400 con
        # error_subcode 33 ("object does not exist"), non 404. Va trattato come
        # rimosso, altrimenti posts_delete lo ritenta ogni minuto per sempre.
        if resp.status_code == 404 or _graph_error(resp).get("error_subcode") == 33:
            log.warning("fb_delete: post %s non esiste piu' su Facebook (HTTP %s), considerato rimosso",
                        post_id, resp.status_code)
            return post_id
        resp.raise_for_status()
        return post_id if resp.json().get("success") else None

    # --- Instagram --------------------------------------------------------
    def ig_publish(self, caption: str, image_urls: list[str]) -> tuple[str, str]:
        token = self.page_access_token()
        ig_id = self.instagram_account_id()
        media_url = f"{self.base_url}/{ig_id}/media"
        images = image_urls[: config.INSTAGRAM_MAX_IMAGES]

        if len(images) == 1:
            resp = http.post(
                media_url,
                data={"image_url": images[0], "caption": caption, "access_token": token},
            )
            resp.raise_for_status()
            creation_id = resp.json()["id"]
        else:
            children = []
            for url in images:
                item = http.post(
                    media_url,
                    data={"image_url": url, "is_carousel_item": "true", "access_token": token},
                )
                item.raise_for_status()
                children.append(item.json()["id"])
            resp = http.post(
                media_url,
                data={
                    "media_type": "CAROUSEL",
                    "children": json.dumps(children),
                    "caption": caption,
                    "access_token": token,
                },
            )
            resp.raise_for_status()
            creation_id = resp.json()["id"]

        publish = http.post(
            f"{self.base_url}/{ig_id}/media_publish",
            data={"creation_id": creation_id, "access_token": token},
        )
        publish.raise_for_status()
        post_id = publish.json().get("id")

        return post_id, self._ig_permalink(post_id, token)

    def _ig_permalink(self, post_id: str, token: str | None) -> str | None:
        """Link pubblico del post appena uscito. Mai bloccante: il post e' gia'
        online, un errore qui faceva risultare fallito il canale e al giro dopo
        il post usciva una seconda volta."""
        try:
            resp = http.get(
                f"{self.base_url}/{post_id}",
                params={"fields": "permalink"},
                headers=_bearer(token),
            )
            return resp.json().get("permalink")
        except Exception:  # noqa: BLE001
            log.warning("ig_publish: post %s pubblicato ma permalink non recuperato", post_id, exc_info=True)
            return None

    def ig_delete(self, post_id: str) -> str | None:
        # L'API Instagram non permette di eliminare i post: v1 si limitava a
        # ricopiare l'id. Manteniamo lo stesso comportamento.
        return post_id

    # --- Commenti (facebook + instagram condividono l'endpoint Graph) -----
    def fb_get_comments(self, post_id: str) -> dict:
        resp = http.get(
            f"{self.base_url}/{post_id}/comments",
            headers=_bearer(self.page_access_token()),
        )
        return resp.json()

    def fb_reply_comment(self, comment_id: str, message: str) -> str | None:
        resp = http.post(
            f"{self.base_url}/{comment_id}/comments",
            data={"message": message, "access_token": self.page_access_token()},
        )
        return resp.json().get("id")

    def ig_get_comments(self, post_id: str) -> dict:
        resp = http.get(
            f"{self.base_url}/{post_id}/comments",
            params={"fields": "text,from,timestamp"},
            headers=_bearer(self.page_access_token()),
        )
        return resp.json()

    # --- Insights (sotto-piano F) ------------------------------------------
    def fb_post_insights(self, post_id: str) -> tuple[dict, dict]:
        """Insights lifetime + contatori di un post della pagina: (insights, campi).
        `post_impressions*` sono ritirate da Meta (06/2026): si usano le "media view"."""
        headers = _bearer(self.page_access_token())
        insights = http.get(
            f"{self.base_url}/{post_id}/insights",
            params={"metric": "post_media_view,post_total_media_view_unique"},
            headers=headers,
        )
        insights.raise_for_status()
        fields = http.get(
            f"{self.base_url}/{post_id}",
            params={
                "fields": "reactions.summary(total_count).limit(0),"
                "comments.summary(total_count).limit(0),shares"
            },
            headers=headers,
        )
        fields.raise_for_status()
        return insights.json(), fields.json()

    def ig_media_insights(self, media_id: str) -> dict:
        resp = http.get(
            f"{self.base_url}/{media_id}/insights",
            params={"metric": "views,reach,likes,comments,shares,saved"},
            headers=_bearer(self.page_access_token()),
        )
        resp.raise_for_status()
        return resp.json()

    def fb_followers(self) -> int | None:
        resp = http.get(
            f"{self.base_url}/{self.page_id}",
            params={"fields": "followers_count"},
            headers=_bearer(self.page_access_token()),
        )
        resp.raise_for_status()
        return resp.json().get("followers_count")

    def ig_followers(self) -> int | None:
        ig_user_id = self.instagram_account_id()
        if not ig_user_id:
            raise RuntimeError("nessun account Instagram collegato alla pagina")
        resp = http.get(
            f"{self.base_url}/{ig_user_id}",
            params={"fields": "followers_count"},
            headers=_bearer(self.user_access_token),
        )
        resp.raise_for_status()
        return resp.json().get("followers_count")

    def ig_reply_comment(self, comment_id: str, message: str) -> str | None:
        resp = http.post(
            f"{self.base_url}/{comment_id}/replies",
            data={"message": message, "access_token": self.page_access_token()},
        )
        return resp.json().get("id")


def _bearer(token: str | None) -> dict:
    return {"Authorization": f"Bearer {token}"}


def _graph_error(resp) -> dict:
    """Oggetto `error` di una risposta Graph fallita ({} se ok o body non JSON)."""
    if resp.status_code < 400:
        return {}
    try:
        return resp.json().get("error") or {}
    except ValueError:
        return {}
