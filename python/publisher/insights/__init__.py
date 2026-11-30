"""Registry delle strategie di lettura insights per-canale (solo social)."""

from publisher.insights.base import METRICS, InsightsFetcher
from publisher.insights.facebook import FacebookInsightsFetcher
from publisher.insights.instagram import InstagramInsightsFetcher
from publisher.insights.linkedin import LinkedInInsightsFetcher
from publisher.insights.newsletter import NewsletterInsightsFetcher

FETCHERS: dict[str, type[InsightsFetcher]] = {
    FacebookInsightsFetcher.key: FacebookInsightsFetcher,
    InstagramInsightsFetcher.key: InstagramInsightsFetcher,
    LinkedInInsightsFetcher.key: LinkedInInsightsFetcher,
    NewsletterInsightsFetcher.key: NewsletterInsightsFetcher,
}

__all__ = ["FETCHERS", "METRICS", "InsightsFetcher"]
