"""The contract with MAM: the signature matches PHP's byte for byte, and a
result can never carry a score. Standard library only — runs anywhere."""
import unittest

from mam_worker.client import sign
from mam_worker.schema import SchemaError, score_like_path, validate_result
from mam_worker import observe


class Signing(unittest.TestCase):
    def test_matches_php(self):
        # php -r 'echo hash_hmac("sha256", "1767225600\nnonce-abcdef0123456789\nclaim\n" . hash("sha256", "{\"worker\":\"w-test\"}"), str_repeat("s", 40));'
        self.assertEqual(sign(1767225600, "nonce-abcdef0123456789", "claim", b'{"worker":"w-test"}', "s" * 40),
                         "eeebe1439255d8aaa1dc5277f54bde73063bd79b2eb90db52a9a09e5b78b32c3")

    def test_action_is_signed(self):
        a = sign(1, "n" * 16, "claim", b"{}", "s" * 40)
        self.assertNotEqual(a, sign(1, "n" * 16, "result", b"{}", "s" * 40))


class NoScore(unittest.TestCase):
    def test_score_like_keys_found_anywhere(self):
        for bad, path in [({"score": 1}, "score"), ({"measurements": {"tempo": {"stability_score": 0.8}}}, "measurements.tempo.stability_score"),
                          ({"observations": [{"observation": "x", "band": "Merit"}]}, "observations.0.band"),
                          ({"measurements": {"grade_estimate": "B"}}, "measurements.grade_estimate"),
                          ({"measurements": {"Rating": 3}}, "measurements.Rating")]:
            self.assertEqual(score_like_path(bad), path)
            with self.assertRaises(SchemaError):
                validate_result(bad)

    def test_ordinary_measurements_pass(self):
        r = {"measurements": {"tempo_bpm": 96.0, "onset_to_beat_ms_mean": -12.0, "loudness_range_db": 18.0, "pitch_offset_cents_sd": 9.0},
             "observations": [{"observation": "The tempo drags here.", "where": "0:10–0:18", "suggestion": "Use a metronome.", "start_s": 10, "end_s": 18}]}
        self.assertIs(validate_result(r), r)

    def test_unknown_top_level_refused(self):
        with self.assertRaises(SchemaError):
            validate_result({"verdict": "good"})
        with self.assertRaises(SchemaError):
            validate_result({"summary": "x"})

    def test_observation_shape(self):
        with self.assertRaises(SchemaError):
            validate_result({"observations": [{"observation": ""}]})
        with self.assertRaises(SchemaError):
            validate_result({"observations": [{"observation": "x", "start_s": -1}]})
        with self.assertRaises(SchemaError):
            validate_result({"observations": [{"observation": "x" * 501}]})


class Observations(unittest.TestCase):
    M = {"duration_s": 60.0, "tempo_bpm": 100.0, "beat_interval_cv": 0.03, "loudness_range_db": 20.0,
         "windows": [{"start_s": 0.0, "end_s": 8.0, "tempo_bpm": 100.0, "pitch_offset_cents": 2.0},
                     {"start_s": 8.0, "end_s": 16.0, "tempo_bpm": 110.0, "pitch_offset_cents": -30.0},
                     {"start_s": 16.0, "end_s": 24.0, "tempo_bpm": 111.0, "pitch_offset_cents": -28.0}]}

    def test_rules_find_and_merge(self):
        obs = observe.draft(self.M)
        tempo = [o for o in obs if "tempo" in o["observation"]]
        flat = [o for o in obs if "flat" in o["observation"]]
        self.assertEqual(len(tempo), 1, obs)
        self.assertEqual((tempo[0]["start_s"], tempo[0]["end_s"]), (8.0, 24.0))
        self.assertEqual(len(flat), 1)
        validate_result({"observations": obs})

    def test_no_numbers_about_the_child(self):
        for o in observe.draft(self.M):
            self.assertNotRegex(o["observation"] + o["suggestion"], r"(?i)\b(score|grade|mark|band|out of \d|/10|%)\b")

    def test_silence(self):
        obs = observe.draft({"duration_s": 30.0, "silent": True})
        self.assertEqual(len(obs), 1)
        self.assertIn("sound", obs[0]["observation"])

    def test_model_cannot_change_times_or_count(self):
        drafts = observe.draft(self.M)
        # No server: the drafts go as they are.
        self.assertEqual(observe.reword(drafts, self.M, None), (drafts, "rules"))
        # An unreachable server: the drafts go as they are.
        self.assertEqual(observe.reword(drafts, self.M, "http://127.0.0.1:9", timeout=2), (drafts, "rules"))


if __name__ == "__main__":
    unittest.main()
