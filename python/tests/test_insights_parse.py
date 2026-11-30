"""Normalizzazione delle risposte insights nel set comune.

Le fixture sono le risposte reali della sonda del 30/11/2026 (Graph v26.0,
LinkedIn-Version 202611), ridotte ai campi che contano.
"""

from publisher.insights import facebook, instagram, linkedin

FB_INSIGHTS = {
    "data": [
        {"name": "post_media_view", "period": "lifetime", "values": [{"value": 3734}]},
        {"name": "post_total_media_view_unique", "period": "lifetime", "values": [{"value": 2612}]},
        # La stessa metrica torna anche per giorno: va ignorata.
        {
            "name": "post_total_media_view_unique",
            "period": "day",
            "values": [{"value": 0, "end_time": "2026-11-27T08:00:00+0000"}],
        },
    ]
}
FB_FIELDS = {
    "reactions": {"data": [], "summary": {"total_count": 113}},
    "comments": {"data": [], "summary": {"total_count": 3}},
    "id": "228097807250915_1632254022247629",
}


def test_facebook_lifetime_only_and_missing_shares_is_zero():
    m = facebook.parse(FB_INSIGHTS, FB_FIELDS)
    assert m == {
        "views": 3734,
        "reach": 2612,
        "reactions": 113,
        "comments": 3,
        "shares": 0,
        "saves": None,
        "clicks": None,
    }


def test_facebook_shares_when_present():
    assert facebook.parse(FB_INSIGHTS, {**FB_FIELDS, "shares": {"count": 7}})["shares"] == 7


def test_facebook_missing_metric_stays_none():
    m = facebook.parse({"data": []}, {})
    assert m["views"] is None and m["reach"] is None and m["reactions"] is None


def test_instagram_maps_all_metrics():
    data = {
        "data": [
            {"name": n, "period": "lifetime", "values": [{"value": v}]}
            for n, v in [("views", 478), ("reach", 303), ("likes", 23), ("comments", 0), ("shares", 0), ("saved", 4)]
        ]
    }
    assert instagram.parse(data) == {
        "views": 478,
        "reach": 303,
        "reactions": 23,
        "comments": 0,
        "shares": 0,
        "saves": 4,
        "clicks": None,
    }


def test_linkedin_maps_share_statistics():
    data = {
        "elements": [
            {
                "totalShareStatistics": {
                    "uniqueImpressionsCount": 41,
                    "shareCount": 0,
                    "engagement": 0.0533,
                    "clickCount": 3,
                    "likeCount": 1,
                    "impressionCount": 75,
                    "commentCount": 0,
                },
                "share": "urn:li:share:7515787428641521664",
            }
        ]
    }
    assert linkedin.parse(data) == {
        "views": 75,
        "reach": 41,
        "reactions": 1,
        "comments": 0,
        "shares": 0,
        "saves": None,
        "clicks": 3,
    }


def test_linkedin_no_elements_is_all_none():
    assert set(linkedin.parse({"elements": []}).values()) == {None}


# --- Newsletter Mailchimp / Brevo -------------------------------------------
from publisher.insights import newsletter  # noqa: E402

# Report reale (sonda 30/11/2026), ridotto.
MAILCHIMP_REPORT = {
    "emails_sent": 2766,
    "bounces": {"hard_bounces": 12, "soft_bounces": 36, "syntax_errors": 0},
    "opens": {"opens_total": 816, "unique_opens": 480, "proxy_excluded_unique_opens": 275},
    "clicks": {"clicks_total": 124, "unique_clicks": 101, "unique_subscriber_clicks": 19},
}


def test_mailchimp_unique_opens_delivered_and_clicking_people():
    assert newsletter.parse_mailchimp(MAILCHIMP_REPORT) == {
        "views": 480,
        "reach": 2718,  # 2766 − 12 − 36
        "reactions": None,
        "comments": None,
        "shares": None,
        "saves": None,
        "clicks": 19,
    }


def test_brevo_global_stats():
    # Forma reale di globalStats (sonda 30/11/2026), valori di esempio.
    stats = {"uniqueClicks": 30, "clickers": 22, "delivered": 1500, "sent": 1520, "uniqueViews": 410, "viewed": 700,
             "appleMppOpens": 120}
    m = newsletter.parse_brevo(stats)
    assert (m["views"], m["reach"], m["clicks"]) == (410, 1500, 22)
    assert m["reactions"] is None


def test_newsletter_missing_fields_stay_none():
    assert set(newsletter.parse_mailchimp({}).values()) == {None}
    assert set(newsletter.parse_brevo({}).values()) == {None}


# GA4 runReport senza dimensioni (sonda 30/11/2026, articolo su www.solutionnow.it).
GA4_REPORT = {
    "metricHeaders": [
        {"name": "screenPageViews", "type": "TYPE_INTEGER"},
        {"name": "totalUsers", "type": "TYPE_INTEGER"},
    ],
    "rows": [{"metricValues": [{"value": "11"}, {"value": "6"}]}],
    "rowCount": 1,
}


def test_ga4_page_views_and_unique_users():
    from publisher.insights.wordpress import parse_ga4

    m = parse_ga4(GA4_REPORT)
    assert m["views"] == 11 and m["reach"] == 6
    assert m["reactions"] is None and m["clicks"] is None


def test_ga4_no_rows_means_zero_visits():
    from publisher.insights.wordpress import parse_ga4

    m = parse_ga4({"rowCount": 0})
    assert m["views"] == 0 and m["reach"] == 0


def test_ga4_page_filter_covers_trailing_slash_and_ignores_query():
    from publisher.insights.wordpress import page_filter

    url = "https://WWW.Example.it/la-transizione-digitale/?utm_source=fb#top"
    assert page_filter(url) == ("www.example.it", ["/la-transizione-digitale", "/la-transizione-digitale/"])
    assert page_filter("https://example.it") == ("example.it", ["/"])
