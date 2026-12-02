"""The measuring pipeline on synthetic audio with KNOWN content. Needs the
audio dependencies (requirements.txt); skipped, and says so, without them."""
import os
import shutil
import subprocess
import tempfile
import unittest

try:
    import numpy as np
    import soundfile as sf
    import librosa  # noqa: F401
    HAVE = shutil.which("ffmpeg") is not None
except Exception:  # pragma: no cover
    HAVE = False

from mam_worker import audio, observe
from mam_worker.schema import validate_result

SR = 22050


def tones(midis, beat_s, sharp_cents=0.0, from_index=10 ** 9):
    out = []
    for i, m in enumerate(midis):
        f = 440.0 * 2 ** ((m - 69 + (sharp_cents / 100.0 if i >= from_index else 0)) / 12)
        n = int(beat_s * 0.85 * SR)
        t = np.arange(n) / SR
        out.append(0.3 * np.sin(2 * np.pi * f * t) * np.minimum(1, t * 40) * np.exp(-t * 1.5))
        out.append(np.zeros(int(beat_s * 0.15 * SR)))
    return np.concatenate(out).astype(np.float32)


@unittest.skipUnless(HAVE, "audio dependencies or ffmpeg not installed")
class Pipeline(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.mkdtemp()

    def tearDown(self):
        shutil.rmtree(self.dir, ignore_errors=True)

    def wav(self, y):
        p = os.path.join(self.dir, "in.wav")
        sf.write(p, y, SR)
        return p

    def test_known_notes_and_tempo(self):
        scale = [60, 62, 64, 65, 67, 69, 71, 72] * 4                 # 32 notes at 120 bpm
        m = audio.analyse(self.wav(tones(scale, 0.5)), use_basic_pitch=True)
        self.assertAlmostEqual(m["tempo_bpm"], 120, delta=6)
        self.assertGreater(m["onset_count"], 28)
        self.assertLess(abs(m["pitch_offset_cents_mean"]), 10)       # pure equal-tempered tones
        if "notes" in m:                                              # basic-pitch installed
            got = [n["midi"] for n in m["notes"] if n["end_s"] - n["start_s"] > 0.15][:8]
            self.assertEqual(got, scale[:8])

    def test_detects_a_planted_problem_and_says_where(self):
        scale = [60, 62, 64, 65, 67, 69, 71, 72] * 8                  # 64 notes, the second half 35 cents sharp
        m = audio.analyse(self.wav(tones(scale, 0.5, sharp_cents=35, from_index=32)), use_basic_pitch=False)
        obs = observe.draft(m)
        sharp = [o for o in obs if "sharp" in o["observation"] and o.get("start_s") is not None]
        self.assertTrue(sharp, obs)
        self.assertGreaterEqual(sharp[0]["start_s"], 14.0)            # the problem starts at 16 s, not before
        validate_result({"measurements": m, "observations": obs})

    def test_extract_from_a_video_container(self):
        w = self.wav(tones([69] * 8, 0.5))
        mp4 = os.path.join(self.dir, "v.mp4")
        subprocess.run(["ffmpeg", "-nostdin", "-loglevel", "error", "-y", "-f", "lavfi", "-i", "color=c=black:s=320x240:d=4",
                        "-i", w, "-shortest", "-c:v", "libx264", "-preset", "ultrafast", "-c:a", "aac", mp4], check=True)
        ex = audio.extract(mp4, self.dir, 60)
        self.assertTrue(ex["has_video"] and os.path.exists(ex["wav"]))
        self.assertLess(audio.frame_brightness(ex["keyframes"]), 0.05)  # black frames read as dark
        self.assertTrue(any("dark" in o["observation"] for o in observe.draft(audio.analyse(ex["wav"], False), 0.02)))

    def test_silence_says_so(self):
        m = audio.analyse(self.wav(np.zeros(SR * 3, dtype=np.float32)), use_basic_pitch=False)
        self.assertTrue(m.get("silent"))


if __name__ == "__main__":
    unittest.main()
