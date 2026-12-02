/* MAM Academy — measure a performance ON THE DEVICE before it is uploaded.
 *
 * window.MAM_PREANALYSIS.measure(file, { maxSeconds }) → Promise<measurements|null>
 *
 * Uses the same pitch detector and segmenter as the notation page
 * (notation.js: detectPitchAC, segmentFrames, estimateTempo), so nothing new is
 * loaded and nothing leaves the device while measuring. The result is a
 * handful of NUMBERS — duration, how much of it is pitched, the onsets, a tempo
 * estimate, how far notes sit from the nearest semitone, the loudness range —
 * that the analysis worker (workers/video-analysis/) compares with its own.
 * Never a score: nothing here judges the playing, and the server refuses a
 * result that tries to (video-analysis.php).
 *
 * Best effort by design: a browser that cannot decode the file's audio, or a
 * file too large to decode in memory, gives null and the upload carries on.
 */
(function (root) {
  'use strict';

  var FRAME = 2048, HOP = 1024, MAX_BYTES = 200 * 1024 * 1024;

  function pct(sorted, p) {
    if (!sorted.length) return null;
    var i = Math.min(sorted.length - 1, Math.max(0, Math.round(p * (sorted.length - 1))));
    return sorted[i];
  }
  function round(x, d) { var m = Math.pow(10, d || 0); return Math.round(x * m) / m; }

  /* Pure: per-frame samples [{t(ms), midi|null, rms}] → the measurements. */
  function summarise(frames, N) {
    N = N || (root.MAM_NOTATION || {});
    var durMs = frames.length ? frames[frames.length - 1].t : 0;
    var voiced = frames.filter(function (f) { return f.midi != null; });
    var segs = N.segmentFrames ? N.segmentFrames(frames, {}) : [];
    var notes = segs.filter(function (s) { return s.key != null; });
    var cents = voiced.map(function (f) { return (f.midi - Math.round(f.midi)) * 100; });
    var meanAbs = cents.length ? cents.reduce(function (a, c) { return a + Math.abs(c); }, 0) / cents.length : null;
    var mean = cents.length ? cents.reduce(function (a, c) { return a + c; }, 0) / cents.length : null;
    var sd = cents.length ? Math.sqrt(cents.reduce(function (a, c) { return a + (c - mean) * (c - mean); }, 0) / cents.length) : null;
    var rms = voiced.map(function (f) { return f.rms || 0; }).filter(function (x) { return x > 0; }).sort(function (a, b) { return a - b; });
    var lo = pct(rms, 0.05), hi = pct(rms, 0.95);
    var gaps = [];
    for (var i = 1; i < notes.length; i++) gaps.push(notes[i].start - notes[i - 1].start);
    var gm = gaps.length ? gaps.reduce(function (a, g) { return a + g; }, 0) / gaps.length : null;
    var gsd = gaps.length ? Math.sqrt(gaps.reduce(function (a, g) { return a + (g - gm) * (g - gm); }, 0) / gaps.length) : null;
    return {
      source: 'browser',
      duration_s: round(durMs / 1000, 2),
      voiced_ratio: frames.length ? round(voiced.length / frames.length, 3) : 0,
      notes_count: notes.length,
      onsets_s: notes.slice(0, 200).map(function (s) { return round(s.start / 1000, 2); }),
      tempo_bpm: N.estimateTempo ? N.estimateTempo(frames, {}) : null,
      pitch_offset_cents_mean_abs: meanAbs == null ? null : round(meanAbs, 1),
      pitch_offset_cents_sd: sd == null ? null : round(sd, 1),
      onset_interval_cv: gm ? round(gsd / gm, 3) : null,
      loudness_range_db: lo && hi ? round(20 * Math.log10(hi / lo), 1) : null
    };
  }

  /* Pure: a mono Float32Array at sampleRate → per-frame samples. */
  function framesOf(data, sampleRate, maxSeconds, N) {
    N = N || (root.MAM_NOTATION || {});
    var end = Math.min(data.length, Math.floor((maxSeconds || 900) * sampleRate));
    var out = [];
    for (var s = 0; s + FRAME <= end; s += HOP) {
      var buf = data.subarray(s, s + FRAME), e = 0;
      for (var k = 0; k < buf.length; k++) e += buf[k] * buf[k];
      var p = N.detectPitchAC(buf, sampleRate);
      out.push({ t: (s / sampleRate) * 1000, rms: Math.sqrt(e / buf.length),
                 midi: p ? 69 + 12 * Math.log(p.hz / 440) / Math.LN2 : null });
    }
    return out;
  }

  function measure(file, opts) {
    opts = opts || {};
    var N = root.MAM_NOTATION, AC = root.AudioContext || root.webkitAudioContext;
    if (!N || !AC || !file || file.size > MAX_BYTES || !file.arrayBuffer) return Promise.resolve(null);
    var ac;
    return file.arrayBuffer().then(function (ab) {
      ac = new AC();
      return new Promise(function (ok, no) { ac.decodeAudioData(ab, ok, no); });
    }).then(function (audio) {
      var frames = framesOf(audio.getChannelData(0), audio.sampleRate, opts.maxSeconds || 900, N);
      return summarise(frames, N);
    }).catch(function () { return null; }).then(function (m) {
      try { if (ac && ac.close) ac.close(); } catch (e) {}
      return m;
    });
  }

  var api = { measure: measure, summarise: summarise, framesOf: framesOf };
  if (typeof window !== 'undefined') window.MAM_PREANALYSIS = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
