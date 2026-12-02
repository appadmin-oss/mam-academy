"""Measuring a performance. Numbers only — nothing here judges the playing.

extract(): ffmpeg → mono 22.05 kHz WAV, plus a few small keyframes (only their
brightness is measured, to say "the video is too dark to see posture").

analyse(): from the WAV —
  · tempo: beat tracking (librosa), the beat-to-beat interval variation, and a
    local tempo per window, so an observation can say WHERE the pulse moved;
  · timing: onsets (librosa) and how far each lands from the nearest beat;
  · dynamics: RMS loudness, its 5th–95th percentile range, per window;
  · pitch: pYIN f0 (librosa) — how far voiced frames sit from the nearest
    equal-tempered semitone, and the per-window trend (drift);
  · notes: Spotify's basic-pitch (ONNX, Apache-2.0) when installed — count and
    the first events; pYIN still runs without it.

Every window is WINDOW_S seconds, so "where" is a time range the teacher can
seek to. Bar numbers are estimated from the beat grid assuming 4/4 and are
labelled "about".
"""
from __future__ import annotations

import json
import os
import subprocess

import numpy as np

SR = 22050
WINDOW_S = 8.0


def tool_versions() -> dict:
    out = {}
    try:
        import librosa
        out["librosa"] = librosa.__version__
    except Exception:
        pass
    out["numpy"] = np.__version__
    try:
        from importlib.metadata import version
        out["basic_pitch"] = version("basic-pitch")
    except Exception:
        pass
    try:
        v = subprocess.run(["ffmpeg", "-version"], capture_output=True, text=True, timeout=10).stdout.split("\n")[0]
        out["ffmpeg"] = v.split(" ")[2] if v.startswith("ffmpeg version") else "unknown"
    except Exception:
        pass
    return out


def extract(src: str, workdir: str, max_seconds: int, keyframes: int = 3, timeout: int = 600) -> dict:
    wav = os.path.join(workdir, "audio.wav")
    subprocess.run(["ffmpeg", "-nostdin", "-hide_banner", "-loglevel", "error", "-y", "-i", src, "-t", str(max_seconds),
                    "-vn", "-ac", "1", "-ar", str(SR), "-f", "wav", wav], check=True, timeout=timeout)
    probe = subprocess.run(["ffprobe", "-v", "error", "-show_entries", "format=duration:stream=codec_type",
                            "-of", "json", src], capture_output=True, text=True, timeout=60)
    info = json.loads(probe.stdout or "{}")
    has_video = any(s.get("codec_type") == "video" for s in info.get("streams", []))
    dur = float(info.get("format", {}).get("duration") or 0)
    frames = []
    if has_video and dur > 0:
        for i in range(keyframes):
            t = dur * (i + 1) / (keyframes + 1)
            out = os.path.join(workdir, f"kf{i}.gray")
            r = subprocess.run(["ffmpeg", "-nostdin", "-loglevel", "error", "-y", "-ss", f"{t:.2f}", "-i", src, "-frames:v", "1",
                                "-vf", "scale=160:-2,format=gray", "-f", "rawvideo", out], timeout=60)
            if r.returncode == 0 and os.path.exists(out):
                frames.append(out)
    return {"wav": wav, "has_video": has_video, "container_duration_s": dur, "keyframes": frames}


def frame_brightness(paths: list[str]) -> float | None:
    vals = []
    for p in paths:
        b = np.fromfile(p, dtype=np.uint8)
        if b.size:
            vals.append(float(b.mean()) / 255.0)
    return round(float(np.mean(vals)), 3) if vals else None


def _windows(duration: float) -> list[tuple[float, float]]:
    n = max(1, int(np.ceil(duration / WINDOW_S)))
    return [(i * WINDOW_S, min(duration, (i + 1) * WINDOW_S)) for i in range(n)]


def _r(x, d=3):
    return None if x is None or not np.isfinite(x) else round(float(x), d)


def analyse(wav: str, use_basic_pitch: bool = True) -> dict:
    import librosa

    y, sr = librosa.load(wav, sr=SR, mono=True)
    duration = len(y) / sr
    m: dict = {"duration_s": _r(duration, 2)}
    if duration < 1.0 or float(np.max(np.abs(y))) < 1e-4:
        m["silent"] = True
        return m

    # Tempo and the beat grid.
    tempo, beats = librosa.beat.beat_track(y=y, sr=sr, units="time")
    beats = np.asarray(beats, dtype=float)
    ibi = np.diff(beats)
    m["tempo_bpm"] = _r(float(np.atleast_1d(tempo)[0]), 1)
    m["beat_count"] = int(len(beats))
    m["beat_interval_cv"] = _r(float(np.std(ibi) / np.mean(ibi))) if len(ibi) > 2 else None

    # Onsets, and how far each lands from the nearest beat.
    onsets = librosa.onset.onset_detect(y=y, sr=sr, units="time", backtrack=False)
    m["onset_count"] = int(len(onsets))
    dev_ms = None
    if len(beats) > 1 and len(onsets):
        nearest = beats[np.clip(np.searchsorted(beats, onsets), 0, len(beats) - 1)]
        prev = beats[np.clip(np.searchsorted(beats, onsets) - 1, 0, len(beats) - 1)]
        d = np.where(np.abs(onsets - nearest) < np.abs(onsets - prev), onsets - nearest, onsets - prev)
        dev_ms = d * 1000.0
        m["onset_to_beat_ms_mean_abs"] = _r(float(np.mean(np.abs(dev_ms))), 1)
        m["onset_to_beat_ms_mean"] = _r(float(np.mean(dev_ms)), 1)   # negative = ahead of the beat

    # Dynamics.
    rms = librosa.feature.rms(y=y)[0]
    rt = librosa.times_like(rms, sr=sr)
    db = 20 * np.log10(np.maximum(rms, 1e-6))
    loud = db[db > (db.max() - 50)]
    m["loudness_range_db"] = _r(float(np.percentile(loud, 95) - np.percentile(loud, 5)), 1) if loud.size else None

    # Pitch (pYIN): offset from the nearest semitone, in cents.
    f0, voiced, _ = librosa.pyin(y, fmin=librosa.note_to_hz("C2"), fmax=librosa.note_to_hz("C7"), sr=sr)
    ft = librosa.times_like(f0, sr=sr)
    ok = voiced & np.isfinite(f0)
    cents = np.full_like(f0, np.nan)
    if ok.any():
        midi = librosa.hz_to_midi(f0[ok])
        cents[ok] = (midi - np.round(midi)) * 100.0
        m["voiced_ratio"] = _r(float(ok.mean()))
        m["pitch_offset_cents_mean"] = _r(float(np.nanmean(cents)), 1)
        m["pitch_offset_cents_sd"] = _r(float(np.nanstd(cents)), 1)
    else:
        m["voiced_ratio"] = 0.0

    # Per window: where things change.
    win = []
    for a, b in _windows(duration):
        w = {"start_s": _r(a, 2), "end_s": _r(b, 2)}
        bw = beats[(beats >= a) & (beats < b)]
        if len(bw) > 2:
            w["tempo_bpm"] = _r(60.0 / float(np.mean(np.diff(bw))), 1)
        if dev_ms is not None:
            # Median, and only past the first two beats: a beat tracker's opening
            # beats are where its phase is least sure, and one stray onset must
            # not make a window read as "ahead".
            sel = (onsets >= max(a, beats[1] if len(beats) > 1 else a)) & (onsets < b)
            if sel.sum() >= 4:
                w["onset_to_beat_ms_mean"] = _r(float(np.median(dev_ms[sel])), 1)
        sel = (rt >= a) & (rt < b)
        if sel.any():
            w["loudness_db"] = _r(float(np.mean(db[sel])), 1)
        sel = (ft >= a) & (ft < b) & ok
        if sel.sum() >= 10:
            w["pitch_offset_cents"] = _r(float(np.nanmean(cents[sel])), 1)
        if len(beats) > 4:
            w["bar_from"] = int(np.searchsorted(beats, a) // 4) + 1
            w["bar_to"] = max(w["bar_from"], int(np.searchsorted(beats, b) // 4) + 1)
        win.append(w)
    m["windows"] = win

    po = [(w["start_s"], w["pitch_offset_cents"]) for w in win if "pitch_offset_cents" in w]
    if len(po) >= 3:
        xs, ys = np.array([p[0] for p in po]), np.array([p[1] for p in po])
        m["pitch_drift_cents_per_min"] = _r(float(np.polyfit(xs, ys, 1)[0] * 60.0), 1)

    if use_basic_pitch:
        notes = basic_pitch_notes(wav)
        if notes is not None:
            m["notes_count"] = len(notes)
            m["notes"] = notes[:200]
    return m


def basic_pitch_notes(wav: str) -> list | None:
    """Spotify basic-pitch through its bundled ONNX model, or None when not installed."""
    try:
        from basic_pitch import FilenameSuffix, build_icassp_2022_model_path
        from basic_pitch.inference import predict
    except Exception:
        return None
    try:
        _, _, events = predict(wav, build_icassp_2022_model_path(FilenameSuffix.onnx))
    except Exception:
        return None
    out = []
    for e in sorted(events, key=lambda e: e[0]):
        start, end, pitch = float(e[0]), float(e[1]), int(e[2])
        out.append({"start_s": round(start, 3), "end_s": round(end, 3), "midi": pitch})
    return out
