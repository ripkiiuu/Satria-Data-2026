// Original deterministic synthesized temp score/foley. No sampled soundtrack.
import { writeFileSync } from "node:fs";
const rate = 48000,
  seconds = 60,
  n = rate * seconds;
const left = new Float32Array(n),
  right = new Float32Array(n);
let seed = 1729;
const noise = () => {
  seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
  return seed / 2147483648 - 1;
};
let lowL = 0,
  lowR = 0;
for (let i = 0; i < n; i++) {
  const t = i / rate;
  if (t >= 55) continue;
  const a = noise(),
    b = noise();
  lowL = 0.985 * lowL + 0.015 * a;
  lowR = 0.985 * lowR + 0.015 * b;
  const fade = Math.min(1, t / 2),
    rain = t < 45 ? 0.065 : 0.014;
  const swell = 0.5 + 0.5 * Math.sin(t * 0.37);
  const drone =
    t < 45
      ? (0.025 + 0.035 * Math.min(1, t / 38)) *
        (Math.sin(2 * Math.PI * 43.65 * t) +
          0.35 * Math.sin(2 * Math.PI * 65.41 * t))
      : 0;
  left[i] = fade * (rain * (a * 0.45 + lowL * 3) + drone * (0.6 + 0.4 * swell));
  right[i] =
    fade * (rain * (b * 0.45 + lowR * 3) + drone * (0.6 + 0.4 * swell));
}
function hit(start, duration, fn, pan = 0) {
  const offset = Math.round(start * rate);
  for (let j = 0; j < duration * rate && offset + j < n; j++) {
    const t = j / rate,
      v = fn(t);
    left[offset + j] += v * (1 - pan * 0.4);
    right[offset + j] += v * (1 + pan * 0.4);
  }
}
for (const t of [1.2, 7.3, 21, 32])
  hit(
    t,
    3.8,
    (t) => noise() * 0.22 * Math.exp(-t * 1.1) * Math.sin(t * 38) ** 2,
  );
for (let t = 4.3; t < 8.4; t += 0.17 + Math.abs(noise()) * 0.18)
  hit(t, 0.045, (t) => noise() * 0.1 * Math.exp(-t * 110), -0.3);
hit(10, 0.5, (t) => noise() * 0.13 * Math.exp(-t * 10));
hit(
  10,
  2,
  (t) => 0.2 * Math.sin(2 * Math.PI * (48 * t - 4 * t * t)) * Math.exp(-t * 3),
);
for (const start of [16.1, 18.5]) {
  hit(
    start,
    0.7,
    (t) =>
      (noise() * 0.17 +
        Math.sin(2 * Math.PI * 2810 * t) * 0.12 +
        Math.sin(2 * Math.PI * 4133 * t) * 0.08) *
      Math.exp(-t * 11),
  );
  for (let k = 0; k < 7; k++)
    hit(
      start + 0.07 + k * 0.045,
      0.12,
      (t) =>
        Math.sin(2 * Math.PI * (1800 + k * 419) * t) *
        0.065 *
        Math.exp(-t * 45),
      noise(),
    );
}
for (let t = 20; t < 45; t += 1.1) {
  hit(
    t,
    0.35,
    (t) => 0.12 * Math.sin(2 * Math.PI * 57 * t) * Math.exp(-t * 15),
  );
  hit(
    t + 0.2,
    0.3,
    (t) => 0.075 * Math.sin(2 * Math.PI * 49 * t) * Math.exp(-t * 17),
  );
}
for (const t of [23.4, 25.4, 27.8, 33])
  hit(t, 0.18, (t) => noise() * 0.09 * Math.exp(-t * 35));
for (let t = 45; t < 55; t++)
  hit(
    t,
    0.07,
    (t) => 0.09 * Math.sin(2 * Math.PI * 1300 * t) * Math.exp(-t * 75),
  );
for (let t = 45.2; t < 54; t += 2)
  hit(t, 1.3, (t) => noise() * 0.035 * Math.sin((Math.PI * t) / 1.3) ** 2);
// Silence from 55.000 through 56.000; closing bass enters after the end card.
hit(
  56.2,
  3.5,
  (t) =>
    0.22 *
    Math.sin(2 * Math.PI * (40 * t - 1.4 * t * t)) *
    Math.exp(-t * 1.6) *
    Math.min(1, t * 30),
);
const bytes = Buffer.alloc(44 + n * 4);
bytes.write("RIFF", 0);
bytes.writeUInt32LE(36 + n * 4, 4);
bytes.write("WAVEfmt ", 8);
bytes.writeUInt32LE(16, 16);
bytes.writeUInt16LE(1, 20);
bytes.writeUInt16LE(2, 22);
bytes.writeUInt32LE(rate, 24);
bytes.writeUInt32LE(rate * 4, 28);
bytes.writeUInt16LE(4, 32);
bytes.writeUInt16LE(16, 34);
bytes.write("data", 36);
bytes.writeUInt32LE(n * 4, 40);
let peak = 0,
  silentPeak = 0;
for (let i = 0; i < n; i++) {
  peak = Math.max(peak, Math.abs(left[i]), Math.abs(right[i]));
  if (i >= 55 * rate && i < 56 * rate)
    silentPeak = Math.max(silentPeak, Math.abs(left[i]), Math.abs(right[i]));
  bytes.writeInt16LE(
    Math.round(Math.max(-1, Math.min(1, left[i])) * 32767),
    44 + i * 4,
  );
  bytes.writeInt16LE(
    Math.round(Math.max(-1, Math.min(1, right[i])) * 32767),
    46 + i * 4,
  );
}
if (peak >= 1 || silentPeak !== 0) throw new Error("Audio validation failed");
writeFileSync("public/film/sound-design.wav", bytes);
console.log({ duration: seconds, rate, channels: 2, peak, silentPeak });
