"""The result the worker sends back, and the rule it may never break.

MAM refuses a result carrying any score-like key (video-analysis.php,
mam_va_score_like_path). This mirrors that rule HERE as well, so a bug in the
observation writer fails loudly on the worker instead of being refused later.
"""
from __future__ import annotations

import math
import re

SCORE_LIKE = re.compile(
    r"(^|[_-])(score|scores|scored|mark|marks|marking|grade|grades|grading|band|bands|rating|ratings|rank|ranking|points|pass|fail|verdict)([_-]|$)"
    r"|^(score|mark|grade|band|rating|rank)", re.I)
ALLOWED_TOP = {"measurements", "observations", "tool_versions", "transcript", "duration_s"}
OBS_KEYS = {"observation", "where", "suggestion", "start_s", "end_s"}
MAX_OBS = 20
MAX_LEN = 500


class SchemaError(ValueError):
    pass


def score_like_path(v, at: str = "") -> str | None:
    if isinstance(v, dict):
        for k, x in v.items():
            p = f"{at}.{k}" if at else str(k)
            if isinstance(k, str) and SCORE_LIKE.search(k):
                return p
            deep = score_like_path(x, p)
            if deep:
                return deep
    elif isinstance(v, list):
        for i, x in enumerate(v):
            deep = score_like_path(x, f"{at}.{i}" if at else str(i))
            if deep:
                return deep
    return None


def clean_number(x):
    if isinstance(x, bool) or x is None:
        return x
    if isinstance(x, (int, float)):
        return None if (isinstance(x, float) and not math.isfinite(x)) else round(float(x), 4) if isinstance(x, float) else x
    return x


def validate_result(r: dict) -> dict:
    extra = set(r) - ALLOWED_TOP
    if extra:
        raise SchemaError(f"unexpected field: {sorted(extra)[0]}")
    bad = score_like_path(r)
    if bad:
        raise SchemaError(f"score-like field: {bad}")
    obs = r.get("observations", [])
    if not isinstance(obs, list) or len(obs) > MAX_OBS:
        raise SchemaError("observations must be a list of at most 20")
    for o in obs:
        if not isinstance(o, dict) or set(o) - OBS_KEYS or not str(o.get("observation", "")).strip():
            raise SchemaError("each observation needs text and only the known keys")
        for k in ("observation", "where", "suggestion"):
            if len(str(o.get(k, ""))) > MAX_LEN:
                raise SchemaError(f"{k} too long")
        for k in ("start_s", "end_s"):
            if o.get(k) is not None and not (isinstance(o[k], (int, float)) and 0 <= o[k] < 86400):
                raise SchemaError(f"{k} must be seconds")
    return r
