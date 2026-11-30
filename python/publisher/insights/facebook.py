from __future__ import annotations

from publisher import config
from publisher.insights.base import InsightsFetcher, empty
from publisher.integrations.meta import Meta


class FacebookInsightsFetcher(InsightsFetcher):
    key = "facebook"

    def fetch(self) -> dict:
        meta = Meta(page_id=self.post["meta_page_id"], user_access_token=config.META_USER_ACCESS_TOKEN)
        return parse(*meta.fb_post_insights(self.remote_post_id))


def parse(insights: dict, fields: dict) -> dict:
    """`insights`: /{post}/insights; `fields`: /{post}?fields=reactions,comments,shares."""
    lifetime = _lifetime_values(insights)
    metrics = empty()
    metrics.update(
        views=lifetime.get("post_media_view"),
        reach=lifetime.get("post_total_media_view_unique"),
        reactions=_summary_count(fields, "reactions"),
        comments=_summary_count(fields, "comments"),
        # Graph omette `shares` quando nessuno ha condiviso: assente = 0.
        shares=int((fields.get("shares") or {}).get("count") or 0),
    )
    return metrics


def _lifetime_values(insights: dict) -> dict:
    # La stessa metrica puo' tornare anche con period=day: si tiene solo lifetime.
    out = {}
    for item in insights.get("data", []):
        if item.get("period") != "lifetime":
            continue
        values = item.get("values") or []
        if values and isinstance(values[-1].get("value"), (int, float)):
            out[item["name"]] = int(values[-1]["value"])
    return out


def _summary_count(fields: dict, key: str) -> int | None:
    total = ((fields.get(key) or {}).get("summary") or {}).get("total_count")
    return int(total) if total is not None else None
