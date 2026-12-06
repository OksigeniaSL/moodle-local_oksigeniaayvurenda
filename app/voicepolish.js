// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Ayvurenda: a recorded voice made better, in the browser, before it is sent. The noise of the room is learnt from the
 * quietest moments of the recording itself and taken down where only it sounds (as a program for recording does it,
 * not as a call does, which cuts and opens with each word); the treble a headset or a laptop adds is eased and a thin
 * voice is given some body, each measured on this voice; a gentle compressor brings it closer; and it is set at the
 * level of the others, with a limiter for the knocks. Mono, 48 kHz.
 *
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';

    var N = 2048;
    var HOP = 512;
    // How much the noise goes down, and how far above it a sound has to be to be kept as it is (dB).
    var REDUCTION = 15;
    var SENSITIVITY = 6;
    // The level of the others (LUFS) and the ceiling of the knocks (-4 dBFS).
    var TARGET = -20;
    var CEILING = 0.63;

    /**
     * A radix-2 FFT of size n, in place.
     *
     * @param {number} n
     * @return {Function} (re, im, inverse)
     */
    var fftFor = function(n) {
        var levels = Math.round(Math.log(n) / Math.LN2);
        var cos = new Float64Array(n / 2);
        var sin = new Float64Array(n / 2);
        for (var i = 0; i < n / 2; i++) {
            cos[i] = Math.cos(2 * Math.PI * i / n);
            sin[i] = Math.sin(2 * Math.PI * i / n);
        }
        var rev = new Uint32Array(n);
        for (i = 0; i < n; i++) {
            var r = 0;
            var v = i;
            for (var b = 0; b < levels; b++) {
                r = (r << 1) | (v & 1);
                v >>= 1;
            }
            rev[i] = r;
        }
        return function(re, im, inverse) {
            var k;
            for (k = 0; k < n; k++) {
                var j = rev[k];
                if (j > k) {
                    var t = re[k];
                    re[k] = re[j];
                    re[j] = t;
                    t = im[k];
                    im[k] = im[j];
                    im[j] = t;
                }
            }
            var sign = inverse ? 1 : -1;
            for (var size = 2; size <= n; size *= 2) {
                var half = size / 2;
                var step = n / size;
                for (var start = 0; start < n; start += size) {
                    for (k = 0; k < half; k++) {
                        var c = cos[k * step];
                        var s = sign * sin[k * step];
                        var a = start + k;
                        var z = a + half;
                        var tr = re[z] * c - im[z] * s;
                        var ti = re[z] * s + im[z] * c;
                        re[z] = re[a] - tr;
                        im[z] = im[a] - ti;
                        re[a] += tr;
                        im[a] += ti;
                    }
                }
            }
            if (inverse) {
                for (k = 0; k < n; k++) {
                    re[k] /= n;
                    im[k] /= n;
                }
            }
        };
    };

    /**
     * A biquad of the cookbook (R. Bristow-Johnson), as its five coefficients.
     *
     * @param {string} kind highpass, peaking or lowshelf.
     * @param {number} f Hz.
     * @param {number} q
     * @param {number} gain dB (peaking and lowshelf).
     * @param {number} rate
     * @return {number[]} b0, b1, b2, a1, a2 (a0 = 1).
     */
    var biquad = function(kind, f, q, gain, rate) {
        var w = 2 * Math.PI * f / rate;
        var cw = Math.cos(w);
        var sw = Math.sin(w);
        var alpha = sw / (2 * q);
        var A = Math.pow(10, gain / 40);
        var b0, b1, b2, a0, a1, a2;
        if (kind === 'highpass') {
            b0 = (1 + cw) / 2;
            b1 = -(1 + cw);
            b2 = (1 + cw) / 2;
            a0 = 1 + alpha;
            a1 = -2 * cw;
            a2 = 1 - alpha;
        } else if (kind === 'peaking') {
            b0 = 1 + alpha * A;
            b1 = -2 * cw;
            b2 = 1 - alpha * A;
            a0 = 1 + alpha / A;
            a1 = -2 * cw;
            a2 = 1 - alpha / A;
        } else {
            var root = 2 * Math.sqrt(A) * alpha;
            b0 = A * ((A + 1) - (A - 1) * cw + root);
            b1 = 2 * A * ((A - 1) - (A + 1) * cw);
            b2 = A * ((A + 1) - (A - 1) * cw - root);
            a0 = (A + 1) + (A - 1) * cw + root;
            a1 = -2 * ((A - 1) + (A + 1) * cw);
            a2 = (A + 1) + (A - 1) * cw - root;
        }
        return [b0 / a0, b1 / a0, b2 / a0, a1 / a0, a2 / a0];
    };

    /**
     * A running biquad: one sample in, one out.
     *
     * @param {number[]} c Its coefficients.
     * @return {Function}
     */
    var runner = function(c) {
        var x1 = 0;
        var x2 = 0;
        var y1 = 0;
        var y2 = 0;
        return function(x) {
            var y = c[0] * x + c[1] * x1 + c[2] * x2 - c[3] * y1 - c[4] * y2;
            x2 = x1;
            x1 = x;
            y2 = y1;
            y1 = y;
            return y;
        };
    };

    // A pause for the page between slices of work, so that it keeps answering.
    var breathe = function() {
        return new Promise(function(resolve) {
            window.setTimeout(resolve, 0);
        });
    };

    /**
     * Integrated loudness (ITU-R BS.1770, at 48 kHz): K-weighted, in blocks of 400 ms every 100 ms, gated.
     *
     * @param {Float32Array} x
     * @return {number} LUFS (-70 for silence).
     */
    var loudness = function(x) {
        var pre = runner([1.53512485958697, -2.69169618940638, 1.19839281085285, -1.69065929318241, 0.73248077421585]);
        var rlb = runner([1, -2, 1, -1.99004745483398, 0.99007225036621]);
        var step = 4800;
        var sums = [];
        var sum = 0;
        for (var i = 0; i < x.length; i++) {
            var y = rlb(pre(x[i]));
            sum += y * y;
            if ((i + 1) % step === 0) {
                sums.push(sum);
                sum = 0;
            }
        }
        var blocks = [];
        for (i = 3; i < sums.length; i++) {
            var power = (sums[i] + sums[i - 1] + sums[i - 2] + sums[i - 3]) / (4 * step);
            blocks.push(power);
        }
        var lufs = function(p) {
            return -0.691 + 10 * Math.log10(p);
        };
        var kept = blocks.filter(function(p) {
            return p > 0 && lufs(p) > -70;
        });
        if (!kept.length) {
            return -70;
        }
        var mean = kept.reduce(function(a, p) {
            return a + p;
        }, 0) / kept.length;
        var relative = lufs(mean) - 10;
        kept = kept.filter(function(p) {
            return lufs(p) > relative;
        });
        mean = kept.reduce(function(a, p) {
            return a + p;
        }, 0) / Math.max(1, kept.length);
        return lufs(mean);
    };

    /**
     * The voice made better.
     *
     * @param {Float32Array} x Mono, 48 kHz; changed in place.
     * @param {Function} progress Called with 0 to 1.
     * @return {Promise} The same array, and what was done ({noise: bool, presence: dB, body: dB, gain: dB}).
     */
    var polish = async function(x, progress) {
        var rate = 48000;
        var fft = fftFor(N);
        var frames = Math.ceil((x.length + N) / HOP);
        var bins = N / 2 + 1;
        var win = new Float64Array(N);
        for (var i = 0; i < N; i++) {
            win[i] = 0.5 - 0.5 * Math.cos(2 * Math.PI * i / N);
        }
        var startOf = function(f) {
            return f * HOP - N;
        };
        var re = new Float64Array(N);
        var im = new Float64Array(N);
        var load = function(f) {
            var s = startOf(f);
            for (var k = 0; k < N; k++) {
                var at = s + k;
                re[k] = at >= 0 && at < x.length ? x[at] * win[k] : 0;
                im[k] = 0;
            }
        };
        // 1. How loud each frame is, to find the quiet ones (the noise) and the full ones (the voice).
        var energy = new Float32Array(frames);
        for (var f = 0; f < frames; f++) {
            var s0 = Math.max(0, startOf(f));
            var s1 = Math.min(x.length, startOf(f) + N);
            var e = 0;
            for (var k = s0; k < s1; k++) {
                e += x[k] * x[k];
            }
            energy[f] = e / N;
        }
        var sorted = Float32Array.from(energy).sort();
        var quietBelow = sorted[Math.floor(frames * 0.1)];
        var fullAbove = sorted[Math.floor(frames * 0.7)];
        // A recording with no real silence (or none at all) keeps its sound: there is no noise to learn.
        var hasQuiet = fullAbove > 0 && quietBelow < fullAbove * Math.pow(10, -1.5);
        var noise = new Float64Array(bins);
        var quietCount = 0;
        var band = function(power, from, to) {
            var a = Math.floor(from * N / rate);
            var b = Math.ceil(to * N / rate);
            var total = 0;
            for (var j = a; j < b && j < bins; j++) {
                total += power[j];
            }
            return total;
        };
        // The voice's own spectrum: the full frames, from which the noise (a hum, a fan) is taken away before measuring.
        var voiced = new Float64Array(bins);
        var voicedCount = 0;
        var power = new Float64Array(bins);
        for (f = 0; f < frames; f++) {
            var quiet = hasQuiet && energy[f] <= quietBelow;
            var full = energy[f] >= fullAbove;
            if (!quiet && !full) {
                continue;
            }
            load(f);
            fft(re, im, false);
            for (k = 0; k < bins; k++) {
                power[k] = re[k] * re[k] + im[k] * im[k];
            }
            if (quiet) {
                for (k = 0; k < bins; k++) {
                    noise[k] += power[k];
                }
                quietCount++;
            }
            if (full) {
                for (k = 0; k < bins; k++) {
                    voiced[k] += power[k];
                }
                voicedCount++;
            }
            if (f % 400 === 0) {
                progress(0.15 * f / frames);
                await breathe();
            }
        }
        for (k = 0; k < bins; k++) {
            voiced[k] = Math.max(0, voiced[k] / Math.max(1, voicedCount) - (quietCount ? noise[k] / quietCount : 0));
        }
        var low = band(voiced, 80, 200);
        var body = band(voiced, 200, 800);
        var presence = band(voiced, 3200, 6400);
        // 2. The noise taken down, frame by frame, with its gains smoothed in frequency and in time.
        var cleaned = hasQuiet && quietCount > 0;
        if (cleaned) {
            var threshold = Math.pow(10, SENSITIVITY / 10);
            var floor = Math.pow(10, -REDUCTION / 20);
            for (k = 0; k < bins; k++) {
                noise[k] = noise[k] / quietCount * threshold;
            }
            var fps = rate / HOP;
            var down = Math.exp(-1 / (0.10 * fps));
            var up = Math.exp(-1 / (0.02 * fps));
            var gains = new Float64Array(bins);
            var raw = new Float64Array(bins);
            var smooth = new Float64Array(bins);
            gains.fill(1);
            var out = new Float32Array(x.length);
            // A Hann window in and out, a quarter apart: their squares add up to 1.5.
            var norm = 1 / 1.5;
            for (f = 0; f < frames; f++) {
                load(f);
                fft(re, im, false);
                for (k = 0; k < bins; k++) {
                    raw[k] = re[k] * re[k] + im[k] * im[k] > noise[k] ? 1 : floor;
                }
                for (k = 0; k < bins; k++) {
                    var total = 0;
                    var count = 0;
                    for (var d = -3; d <= 3; d++) {
                        if (k + d >= 0 && k + d < bins) {
                            total += raw[k + d];
                            count++;
                        }
                    }
                    smooth[k] = total / count;
                    var g = smooth[k] < gains[k] ? gains[k] * down + smooth[k] * (1 - down) : gains[k] * up + smooth[k] * (1 - up);
                    gains[k] = g;
                    re[k] *= g;
                    im[k] *= g;
                    if (k > 0 && k < N / 2) {
                        re[N - k] *= g;
                        im[N - k] *= g;
                    }
                }
                fft(re, im, true);
                var s = startOf(f);
                for (k = 0; k < N; k++) {
                    var at = s + k;
                    if (at >= 0 && at < x.length) {
                        out[at] += re[k] * win[k] * norm;
                    }
                }
                if (f % 300 === 0) {
                    progress(0.15 + 0.55 * f / frames);
                    await breathe();
                }
            }
            x.set(out);
            out = null;
        }
        // 3. The colour: the treble a headset adds, eased; a thin voice given some body. Measured on this voice.
        var ratio = function(a, b) {
            return a > 0 && b > 0 ? 10 * Math.log10(a / b) : 0;
        };
        var bright = ratio(presence, body);
        var thin = ratio(low, body);
        var cut = Math.max(0, Math.min(6, bright + 8));
        // The lows of a voice a little under its body (3 dB), as a close microphone gives them; never more than 3 dB either way.
        var warmth = Math.max(-3, Math.min(3, -3 - thin));
        var chain = [runner(biquad('highpass', 70, Math.SQRT1_2, 0, rate))];
        if (cut > 0.2) {
            chain.push(runner(biquad('peaking', 4500, 0.9, -cut, rate)));
            chain.push(runner(biquad('peaking', 2800, 1.2, -cut / 3, rate)));
        }
        if (Math.abs(warmth) > 0.2) {
            chain.push(runner(biquad('lowshelf', 180, Math.SQRT1_2, warmth, rate)));
        }
        // 4. The colour, then the voice at the level of the others: first, so that what follows works on any voice, loud or
        // soft, the same way.
        for (i = 0; i < x.length; i++) {
            var y = x[i];
            for (var c = 0; c < chain.length; c++) {
                y = chain[c](y);
            }
            x[i] = y;
            if (i % 480000 === 0) {
                progress(0.7 + 0.05 * i / x.length);
                await breathe();
            }
        }
        var first = Math.max(-12, Math.min(24, TARGET - loudness(x)));
        var lift = Math.pow(10, first / 20);
        // 5. A gentle compressor on how loud the voice is over 10 ms (not on its peaks): from 2 dB above its level, 2 to
        // 1, so that only the loudest syllables come down and a voice sounds closer and more even.
        var attack = Math.exp(-1 / (0.010 * rate));
        var release = Math.exp(-1 / (0.15 * rate));
        var env = 0;
        var from = TARGET + 2;
        for (i = 0; i < x.length; i++) {
            var v = x[i] * lift;
            var square = v * v;
            env = square > env ? attack * env + (1 - attack) * square : release * env + (1 - release) * square;
            var over = 10 * Math.log10(env + 1e-12) - from;
            if (over > 0) {
                v *= Math.pow(10, -over * 0.5 / 20);
            }
            x[i] = v;
            if (i % 480000 === 0) {
                progress(0.75 + 0.1 * i / x.length);
                await breathe();
            }
        }
        // 6. What the compressor took, given back, and a limiter that sees 2 ms ahead, so that no knock goes over the
        // ceiling.
        var gain = Math.max(-6, Math.min(12, TARGET - loudness(x)));
        await limit(x, gain, function(part) {
            progress(0.85 + 0.15 * part);
        });
        progress(1);
        return {samples: x, noise: cleaned, presence: -cut, body: warmth, gain: first + gain};
    };

    /**
     * A gain, with a limiter that sees 2 ms ahead, so that no knock goes over the ceiling.
     *
     * @param {Float32Array} x Mono, 48 kHz; changed in place.
     * @param {number} gain dB.
     * @param {Function} progress Called with 0 to 1.
     * @return {Promise}
     */
    var limit = async function(x, gain, progress) {
        var rate = 48000;
        var i;
        var scale = Math.pow(10, gain / 20);
        var ahead = 96;
        var limitRelease = Math.exp(-1 / (0.06 * rate));
        // The gain each sample needs, kept only for the next 2 ms; and a queue of who can still be the least of them.
        var size = ahead + 2;
        var need = new Float32Array(size);
        var queue = new Int32Array(size);
        var head = 0;
        var tail = 0;
        var current = 1;
        for (i = 0; i < x.length + ahead; i++) {
            if (i < x.length) {
                var peak = Math.abs(x[i] * scale);
                need[i % size] = peak > CEILING ? CEILING / peak : 1;
                while (tail > head && need[queue[(tail - 1) % size] % size] >= need[i % size]) {
                    tail--;
                }
                queue[tail % size] = i;
                tail++;
            }
            var o = i - ahead;
            if (o < 0) {
                continue;
            }
            while (tail - head > 1 && queue[head % size] < o) {
                head++;
            }
            var wanted = queue[head % size] >= o ? need[queue[head % size] % size] : 1;
            current = wanted < current ? wanted : limitRelease * current + (1 - limitRelease) * wanted;
            x[o] = x[o] * scale * current;
            if (o % 960000 === 0) {
                progress(o / x.length);
                await breathe();
            }
        }
    };

    /**
     * A voice already recorded, set at the level of the others and nothing else: its gain, with the limiter for the
     * knocks; twice at most, for what the limiter takes from a voice with many. The parts of a reading recorded before
     * «Improve the voice» stayed lower than the ones after it.
     *
     * @param {Float32Array} x Mono, 48 kHz; changed in place.
     * @param {Function} progress Called with 0 to 1.
     * @return {Promise} The same array, and its loudness before and after ({samples, before, after}).
     */
    var level = async function(x, progress) {
        var before = loudness(x);
        var now = before;
        for (var pass = 0; pass < 2 && now > -69 && Math.abs(TARGET - now) >= 0.5; pass++) {
            var gain = Math.max(-12, Math.min(18, TARGET - now));
            await limit(x, gain, function(part) {
                progress((pass + part) / 2);
            });
            now = loudness(x);
        }
        progress(1);
        return {samples: x, before: before, after: now};
    };

    window.ayvVoicePolish = {polish: polish, level: level, loudness: loudness, TARGET: TARGET};
})();
