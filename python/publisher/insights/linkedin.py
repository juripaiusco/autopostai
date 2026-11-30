from __future__ import annotations

from publisher.insights.base import InsightsFetcher, empty
from publisher.integrations.linkedin import LinkedIn

# campo di totalShareStatistics -> colonna del set comune
_MAP = {
    "impressionCount": "views",
    "uniqueImpressionsCount": "reach",
    "likeCount": "reactions",
    "commentCount": "comments",
    "shareCount": "shares",
    "clickCount": "clicks",
}


class LinkedInInsightsFetcher(InsightsFetcher):
    key = "linkedin"

    def fetch(self) -> dict:
        if not self.post.get("linkedin_token") or not self.post.get("linkedin_company_id"):
            raise RuntimeError("account senza connessione LinkedIn")
        linkedin = LinkedIn(token=self.post["linkedin_token"], company_id=self.post["linkedin_company_id"])
        return parse(linkedin.share_statistics(self.remote_post_id))


def parse(data: dict) -> dict:
    metrics = empty()
    elements = data.get("elements") or []
    if not elements:
        return metrics
    stats = elements[0].get("totalShareStatistics") or {}
    for field, column in _MAP.items():
        if isinstance(stats.get(field), (int, float)):
            metrics[column] = int(stats[field])
    return metrics
