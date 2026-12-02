/* Self-test for video-preanalysis.js: a synthetic performance with known
   notes goes through the same detector the browser uses, and the measurements
   come back with the right count, onsets and tempo — and no score anywhere.
   Run: node assets/js/video-preanalysis.selftest.cjs (CI runs it). */
'use strict';
const assert = require('assert');
const N = require('./notation.js');
const VP = require('./video-preanalysis.js');

const sr = 22050;
// Four notes (A4, B4, C#5, E5), 0.5 s each with a 0.1 s gap: 120 bpm-ish onsets every 0.6 s.
const freqs = [440, 493.88, 554.37, 659.25];
const total = Math.round(sr * (0.6 * freqs.length + 0.3));
const data = new Float32Array(total);
freqs.forEach((f, i) => {
  const start = Math.round(sr * (0.6 * i)), len = Math.round(sr * 0.5);
  for (let k = 0; k < len; k++) data[start + k] = 0.4 * Math.sin(2 * Math.PI * f * k / sr);
});

const frames = VP.framesOf(data, sr, 60, N);
const m = VP.summarise(frames, N);
let pass = 0;
function ok(cond, msg) { assert.ok(cond, msg); pass++; }

ok(m.notes_count === 4, 'four notes detected (got ' + m.notes_count + ')');
ok(Math.abs(m.duration_s - 2.6) < 0.2, 'duration about 2.6 s (got ' + m.duration_s + ')');
ok(m.onsets_s.length === 4 && m.onsets_s.every((t, i) => Math.abs(t - 0.6 * i) < 0.12), 'onsets every 0.6 s (got ' + m.onsets_s.join(',') + ')');
ok(m.pitch_offset_cents_mean_abs !== null && m.pitch_offset_cents_mean_abs < 15, 'pure tones sit near their semitones (got ' + m.pitch_offset_cents_mean_abs + ' cents)');
ok(m.onset_interval_cv !== null && m.onset_interval_cv < 0.1, 'evenly spaced notes have a low interval variation (got ' + m.onset_interval_cv + ')');
ok(m.voiced_ratio > 0.6 && m.voiced_ratio < 0.95, 'gaps are counted as unpitched (got ' + m.voiced_ratio + ')');
ok(!Object.keys(m).some(k => /score|mark|grade|band|rating|rank|points/i.test(k)), 'no score-like field in the measurements');

// A silent recording: nothing measured, nothing invented.
const quiet = VP.summarise(VP.framesOf(new Float32Array(sr * 2), sr, 60, N), N);
ok(quiet.notes_count === 0 && quiet.pitch_offset_cents_mean_abs === null, 'silence gives no notes and no pitch figure');

console.log('video-preanalysis self-test: ' + pass + ' passed');
