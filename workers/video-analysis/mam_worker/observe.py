"""From measurements to observations a teacher can use. Never a score.

Two stages, and the order matters:

1. RULES turn the measurements into draft observations, each tied to a time
   range. Every fact in an observation comes from a measurement here.
2. A small local model (llama.cpp's server, an Apache-2.0 / MIT licensed
   model) may only REWORD the drafts into plainer teacher language. It sees
   the measurements and the drafts — never the recording — and its output is
   kept only if it keeps the same number of observations with the same time
   ranges and passes the schema. Otherwise the drafts go as they are. A model
   therefore cannot invent a passage, a problem or a number.

Thresholds are deliberately conservative: an observation should be worth a
teacher's attention, and silence is better than noise.
"""
from __future__ import annotations

import json
import urllib.request

from .schema import SchemaError, validate_result

TEMPO_SHIFT = 0.06          # a window's tempo 6% away from the whole piece's
PULSE_CV = 0.08             # beat-to-beat variation across the piece
AHEAD_MS = 40               # notes landing this far from the beat, on average, in a window
PITCH_CENTS = 20            # a window sitting this far from equal temperament
DRIFT_PER_MIN = 10          # cents a minute
NARROW_DB = 6               # a loudness range narrower than this
DARK = 0.15                 # mean keyframe brightness below this


def mmss(s: float) -> str:
    s = int(round(s))
    return f"{s // 60}:{s % 60:02d}"


def _where(w: dict) -> str:
    t = f"{mmss(w['start_s'])}–{mmss(w['end_s'])}"
    if "bar_from" in w:
        t += f" (about bars {w['bar_from']}–{w['bar_to']})"
    return t


def _obs(text: str, suggestion: str, w: dict | None = None, where: str = "") -> dict:
    o = {"observation": text, "suggestion": suggestion, "where": where}
    if w is not None:
        o.update({"where": _where(w), "start_s": w["start_s"], "end_s": w["end_s"]})
    return o


def spans(win: list[dict], key: str, flagged) -> list[dict]:
    """Consecutive flagged windows with the same sign, merged into one span with the mean value."""
    out, cur = [], None
    for w in win:
        v = w.get(key)
        hit = v is not None and flagged(v)
        sign = (v > 0) if hit else None
        if hit and cur and cur["sign"] == sign and abs(cur["end_s"] - w["start_s"]) < 0.01:
            cur["end_s"] = w["end_s"]; cur["vals"].append(v)
            if "bar_to" in w: cur["bar_to"] = w["bar_to"]
            continue
        if cur: out.append(cur)
        cur = {"start_s": w["start_s"], "end_s": w["end_s"], "sign": sign, "vals": [v], **({k: w[k] for k in ("bar_from", "bar_to") if k in w})} if hit else None
    if cur: out.append(cur)
    for s in out:
        s[key] = round(sum(s["vals"]) / len(s["vals"]), 1)
    return out


def draft(m: dict, brightness: float | None = None) -> list[dict]:
    out: list[dict] = []
    if m.get("silent"):
        return [_obs("Little or no sound was found in the recording.", "Check the microphone was not covered or muted.")]
    win = m.get("windows", [])
    tempo = m.get("tempo_bpm")

    if m.get("beat_interval_cv") is not None and m["beat_interval_cv"] > PULSE_CV:
        out.append(_obs("The pulse is uneven across the piece.", "Practise with a metronome at a comfortable speed before building it up.",
                        where="whole recording"))
    if tempo:
        rel = [dict(w, tempo_rel=(w["tempo_bpm"] - tempo) / tempo) if w.get("tempo_bpm") else dict(w) for w in win]
        shifts = spans(rel, "tempo_rel", lambda v: abs(v) > TEMPO_SHIFT)
        for w in shifts:
            w["tempo_bpm"] = round(tempo * (1 + w["tempo_rel"]), 1)
        for w in sorted(shifts, key=lambda w: -abs(w["tempo_rel"]))[:3]:
            faster = w["tempo_bpm"] > tempo
            out.append(_obs(f"The tempo {'pushes ahead' if faster else 'drags'} here: about {w['tempo_bpm']:.0f} beats a minute against {tempo:.0f} for the piece.",
                            "Isolate this passage and play it with a metronome at the piece's tempo.", w))

    for w in sorted(spans(win, "onset_to_beat_ms_mean", lambda v: abs(v) > AHEAD_MS),
                    key=lambda w: -abs(w["onset_to_beat_ms_mean"]))[:2]:
        ahead = w["onset_to_beat_ms_mean"] < 0
        out.append(_obs(f"Notes tend to land {'ahead of' if ahead else 'behind'} the beat here, by about {abs(w['onset_to_beat_ms_mean']):.0f} ms.",
                        "Clap or count the rhythm aloud for this passage, then play it with the count.", w))

    for w in sorted(spans(win, "pitch_offset_cents", lambda v: abs(v) > PITCH_CENTS),
                    key=lambda w: -abs(w["pitch_offset_cents"]))[:3]:
        sharp = w["pitch_offset_cents"] > 0
        out.append(_obs(f"Pitch sits {'sharp' if sharp else 'flat'} here, by about {abs(w['pitch_offset_cents']):.0f} cents on average.",
                        "Check tuning against a drone or tuner on the held notes in this passage.", w))
    if m.get("pitch_drift_cents_per_min") is not None and abs(m["pitch_drift_cents_per_min"]) > DRIFT_PER_MIN:
        d = m["pitch_drift_cents_per_min"]
        out.append(_obs(f"Pitch drifts {'sharp' if d > 0 else 'flat'} over the performance, about {abs(d):.0f} cents a minute.",
                        "Retune midway, or check whether the drift follows tiredness or a change of position.", where="whole recording"))

    if m.get("loudness_range_db") is not None and m["loudness_range_db"] < NARROW_DB:
        out.append(_obs(f"The loudness stays within a narrow range (about {m['loudness_range_db']:.0f} dB from quiet to loud).",
                        "If the score asks for contrast, mark two places to make it clearly louder or softer.", where="whole recording"))

    if brightness is not None and brightness < DARK:
        out.append(_obs("The video is very dark, so posture and hand position are hard to see.",
                        "Ask for the next recording to be made facing a window or a lamp.", where="whole recording"))
    if not out and tempo:
        out.append(_obs(f"The pulse is steady at about {tempo:.0f} beats a minute, and nothing in the timing, pitch or dynamics measurements stood out.",
                        "", where="whole recording"))
    return out[:12]


SCHEMA = {
    "type": "array",
    "items": {"type": "object", "required": ["observation", "suggestion"],
              "properties": {"observation": {"type": "string", "maxLength": 300}, "suggestion": {"type": "string", "maxLength": 300}},
              "additionalProperties": False},
}

PROMPT = """You help a music teacher. Below are MEASUREMENTS of a student's recorded performance and DRAFT observations made from them.
Rewrite each draft observation and suggestion in plain, kind, specific language a teacher would use. Rules:
- Keep exactly {n} items, in the same order, one for each draft. Do not add or remove any.
- Use only facts in the drafts and measurements. Do not invent passages, notes, or numbers.
- Never give a score, mark, grade, band, level or rating, and never say whether the performance passes.
- Each observation at most two sentences; each suggestion one sentence.
Return only a JSON array of objects with "observation" and "suggestion".

MEASUREMENTS:
{measurements}

DRAFTS:
{drafts}
"""


def reword(drafts: list[dict], m: dict, server: str | None, timeout: int = 120) -> tuple[list[dict], str]:
    """Ask the local model to reword the drafts. Returns (observations, who) — who is 'model' or 'rules'."""
    if not server or not drafts:
        return drafts, "rules"
    compact = {k: v for k, v in m.items() if k not in ("notes", "windows")}
    prompt = PROMPT.format(n=len(drafts), measurements=json.dumps(compact, indent=None),
                           drafts=json.dumps([{"observation": d["observation"], "suggestion": d["suggestion"], "where": d["where"]} for d in drafts]))
    body = json.dumps({"prompt": prompt, "n_predict": 900, "temperature": 0.2, "json_schema": SCHEMA, "cache_prompt": False}).encode()
    try:
        req = urllib.request.Request(server.rstrip("/") + "/completion", data=body, headers={"Content-Type": "application/json"})
        with urllib.request.urlopen(req, timeout=timeout) as r:
            content = json.loads(r.read().decode()).get("content", "")
        items = json.loads(content)
    except Exception:
        return drafts, "rules"
    if not isinstance(items, list) or len(items) != len(drafts):
        return drafts, "rules"
    out = []
    for d, it in zip(drafts, items):
        if not isinstance(it, dict) or not str(it.get("observation", "")).strip():
            return drafts, "rules"
        o = dict(d)                                   # times and "where" are the RULES', never the model's
        o["observation"] = str(it["observation"]).strip()[:500]
        o["suggestion"] = str(it.get("suggestion", "")).strip()[:500]
        out.append(o)
    try:
        validate_result({"observations": out})
    except SchemaError:
        return drafts, "rules"
    return out, "model"
