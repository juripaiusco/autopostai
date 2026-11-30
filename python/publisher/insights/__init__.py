"""Registry delle strategie di lettura insights per-canale (solo social)."""

from publisher.insights.base import METRICS, InsightsFetcher
from publisher.insights.facebook import FacebookInsightsFetcher
from publisher.insights.instagram import InstagramInsightsFetcher
from publisher.insights.linkedin import LinkedInInsightsFetcher

FETCHERS: dict[str, type[InsightsFetcher]] = {
    FacebookInsightsFetcher.key: FacebookInsightsFetcher,
    InstagramInsightsFetcher.key: InstagramInsightsFetcher,
    LinkedInInsightsFetcher.key: LinkedInInsightsFetcher,
}

__all__ = ["FETCHERS", "METRICS", "InsightsFetcher"]
