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
