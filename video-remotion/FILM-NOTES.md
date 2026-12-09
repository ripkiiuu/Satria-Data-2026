# ONE MINUTE BEFORE THE FUTURE

A 60-second cinematic photographic animatic in Remotion.

## Preview

Run `npm.cmd run dev`, then select `OneMinuteBeforeTheFuture`.
Composition: 3840 × 2160, 16:9, 24 fps, 1440 frames. The image is letterboxed inside the 16:9 delivery canvas. Generated plates are 1672 × 941 and are upscaled; this is not native 4K footage.

## Current deliverable

27 authored timeline units, eight generated photographic plates, restrained camera moves, a composited laptop interface and countdown, a duplicate reflection, and original synthesized stereo temp sound design. Images were generated with the built-in image-generation tool and copied into `public/film`. No external runtime asset URLs or copyrighted soundtrack are used.

This is an animatic, not a finished photorealistic live-action or generative-video film. The characters are still photographs. Turning, typing, falling objects, facial performance, and the advancing silhouette require moving footage. The bookshelf insert does not yet show a falling book. Ceramic breakage is represented by prediction/aftermath inserts. The human whisper is currently a subtitle cue, not a recorded voice. Synthesized rain, thunder, breathing, and ceramic transients are temporary sound design rather than field recordings.

## Editorial timing

0–10: storm, apartment, coffee, midnight.
10–20: impossible message, predicted ceramic break, real aftermath.
20–35: disbelief, light failure, shelf, shadow, darkness.
35–48: doorway prediction, empty door, tightening reaction.
48–55: countdown, last look, whisper subtitle, eyes, duplicate reflection.
55–56: pure black and silence.
56–60: final line, restrained bass impact, fade.

The original brief asks for a 60-second countdown to start ten seconds into a 60-second film. Later cuts compress story time, so the countdown is intentionally discontinuous. A literal one-minute lead for every prediction cannot coexist with predictions happening one second later; this animatic follows the brief's dramatic order, not literal real-time causality.

## Source files

- `src/Composition.tsx`: authored shots, laptop composites, typography, framing.
- `src/Root.tsx`: delivery specification.
- `scripts/create-sound-design.mjs`: deterministic original 48 kHz stereo WAV generator.
- `public/film/`: all eight photographic plates and the sound bed.
- `IMAGE-PROMPTS.md`: image direction and reference relationships.

## Validation and finishing

`npm.cmd run lint` checks ESLint and TypeScript.
`node scripts/create-sound-design.mjs` rebuilds the WAV and verifies no clipping and exact silence from 55 through 56 seconds.

For a requested MP4 export: `npx.cmd remotion render OneMinuteBeforeTheFuture out/one-minute-before-the-future.mp4 --codec=h264 --crf=16`.

Before calling this a finished film, replace stills with identity-consistent moving shots, record the whispered line and practical foley, correct the prediction timing with an approved screenplay revision, and review the complete audiovisual export.

