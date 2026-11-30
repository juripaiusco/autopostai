"""Contratto delle strategie di lettura insights per-canale (sotto-piano F).

Ogni strategia chiama il provider e normalizza la risposta nel "set comune"
confrontabile tra Facebook, Instagram e LinkedIn (vedi METRICS). Una metrica che
la piattaforma non fornisce resta None (N/D in UI), mai 0. Il salvataggio e la
scelta di quando leggere sono di InsightRepository, non della strategia.
"""

from __future__ import annotations

from abc import ABC, abstractmethod

METRICS = ("views", "reach", "reactions", "comments", "shares", "saves", "clicks")


def empty() -> dict:
    return dict.fromkeys(METRICS)


class InsightsFetcher(ABC):
    key: str = ""

    def __init__(self, post: dict, remote_post_id: str):
        self.post = post
        self.remote_post_id = remote_post_id

    @abstractmethod
    def fetch(self) -> dict:
        """Legge gli insights lifetime dal provider: dict con le chiavi di METRICS."""

    def simulate(self) -> dict:
        """DRY_RUN: valori finti ma plausibili, stabili per post (niente provider)."""
        seed = int(self.post["id"]) % 97 + 1
        metrics = empty()
        metrics.update(views=seed * 40, reach=seed * 28, reactions=seed, comments=seed // 10, shares=seed // 20)
        return metrics
