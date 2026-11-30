from __future__ import annotations

from publisher import config
from publisher.insights.base import InsightsFetcher, empty
from publisher.integrations.meta import Meta

# nome metrica Instagram -> colonna del set comune
_MAP = {"views": "views", "reach": "reach", "likes": "reactions", "comments": "comments", "shares": "shares", "saved": "saves"}


class InstagramInsightsFetcher(InsightsFetcher):
    key = "instagram"

    def fetch(self) -> dict:
        meta = Meta(page_id=self.post["meta_page_id"], user_access_token=config.META_USER_ACCESS_TOKEN)
        return parse(meta.ig_media_insights(self.remote_post_id))


def parse(insights: dict) -> dict:
    metrics = empty()
    for item in insights.get("data", []):
        column = _MAP.get(item.get("name"))
        values = item.get("values") or []
        if column and values and isinstance(values[-1].get("value"), (int, float)):
            metrics[column] = int(values[-1]["value"])
    return metrics
