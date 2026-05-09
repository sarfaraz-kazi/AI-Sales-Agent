"""Unit tests for rule-based intent parsing (no network)."""

import sys
from pathlib import Path

# Allow `pytest` from backend/ with `PYTHONPATH=.`
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from app.services.intent_parser import intent_parser


def test_price_under():
    r = intent_parser.parse("red saree under 1500")
    assert r.price_max == 1500.0
    assert "red" in r.colors


def test_price_range():
    r = intent_parser.parse("phones 5000 to 15000")
    assert r.price_min == 5000.0
    assert r.price_max == 15000.0


def test_browse_intent():
    r = intent_parser.parse("show me blue shirts")
    assert r.intent == "browse"


def test_mobile_budget():
    r = intent_parser.parse("mobile under 5000")
    assert r.price_max == 5000.0
