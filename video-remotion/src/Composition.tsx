import React from "react";
import {
  AbsoluteFill,
  Audio,
  Img,
  interpolate,
  Sequence,
  staticFile,
  Track,
  useCurrentFrame,
  useVideoConfig,
} from "remotion";
const clamp = { extrapolateLeft: "clamp", extrapolateRight: "clamp" } as const;
const asset = (name: string) => staticFile(`film/${name}.png`);

const Shot: React.FC<{
  image: string;
  seconds: number;
  zoom?: number;
  endZoom?: number;
  origin?: string;
  flicker?: boolean;
  dark?: number;
}> = ({
  image,
  seconds,
  zoom = 1,
  endZoom = 1.04,
  origin = "50% 50%",
  flicker,
  dark = 1,
}) => {
  const f = useCurrentFrame();
  const { fps } = useVideoConfig();
  const dim =
    flicker && ((f > 10 && f < 14) || (f > 20 && f < 23) || (f > 38 && f < 44));
  return (
    <AbsoluteFill style={{ overflow: "hidden", background: "black" }}>
      <Img
        src={asset(image)}
        style={{
          width: "100%",
          height: "100%",
          objectFit: "cover",
          transformOrigin: origin,
          scale: interpolate(f, [0, seconds * fps], [zoom, endZoom], clamp),
          filter: `brightness(${dim ? 0.15 : dark})`,
        }}
      />
    </AbsoluteFill>
  );
};

const Laptop: React.FC<{
  seconds: number;
  mode?: "message" | "feed" | "reflection" | "clock";
  feed?: string;
  count?: number;
  endCount?: number;
  flicker?: boolean;
}> = ({
  seconds,
  mode = "feed",
  feed = "apartment",
  count = 60,
  endCount,
  flicker = false,
}) => {
  const f = useCurrentFrame();
  const { fps } = useVideoConfig();
  const value = Math.max(
    0,
    Math.ceil(
      interpolate(
        f,
        [0, seconds * fps],
        [count, endCount ?? count - seconds],
        clamp,
      ),
    ),
  );
  return (
    <AbsoluteFill style={{ overflow: "hidden" }}>
      <AbsoluteFill
        style={{
          scale: interpolate(f, [0, seconds * fps], [1.12, 1.19], clamp),
        }}
      >
        <Shot
          image={
            count < 54 || mode === "reflection" ? "laptop-empty" : "laptop"
          }
          seconds={seconds}
          endZoom={1}
        />
        <div
          style={{
            position: "absolute",
            left: "24.4%",
            top: "19%",
            width: "51.2%",
            height: "55.4%",
            overflow: "hidden",
            background: "#020506",
            color: "#dce4e3",
            fontFamily: "'Courier New',monospace",
          }}
        >
          {(mode === "feed" || mode === "reflection") && (
            <AbsoluteFill
              style={{
                opacity: mode === "reflection" ? 0.7 : 0.82,
                filter: `saturate(.55) brightness(${flicker && f % 23 < 4 ? 0.15 : 0.85})`,
              }}
            >
              <Shot
                image={mode === "reflection" ? "duplicate" : feed}
                seconds={seconds}
                endZoom={1.04}
              />
            </AbsoluteFill>
          )}
          {mode === "message" && (
            <AbsoluteFill
              style={{
                justifyContent: "center",
                alignItems: "center",
                gap: 65,
              }}
            >
              <div style={{ fontSize: 48, letterSpacing: 5 }}>
                YOU ARE WATCHING THE FUTURE.
              </div>
              <div style={{ fontSize: 150 }}>
                00:{String(value).padStart(2, "0")}
              </div>
            </AbsoluteFill>
          )}
          {mode === "clock" && (
            <AbsoluteFill
              style={{
                justifyContent: "center",
                alignItems: "center",
                fontSize: 170,
                letterSpacing: 12,
              }}
            >
              {f < fps * 0.8 ? "23:59:59" : "00:00:00"}
            </AbsoluteFill>
          )}
          {mode === "feed" && (
            <>
              <div
                style={{
                  position: "absolute",
                  left: 55,
                  top: 40,
                  fontSize: 30,
                  letterSpacing: 5,
                }}
              >
                LIVE · +00:60
              </div>
              <div
                style={{
                  position: "absolute",
                  right: 50,
                  bottom: 35,
                  fontSize: 92,
                  textShadow: "0 2px 15px #000",
                }}
              >
                00:{String(value).padStart(2, "0")}
              </div>
            </>
          )}
          <AbsoluteFill
            style={{
              background:
                "repeating-linear-gradient(0deg,transparent 0px,transparent 5px,rgba(0,0,0,.13) 6px,transparent 7px)",
            }}
          />
        </div>
      </AbsoluteFill>
    </AbsoluteFill>
  );
};

const Finishing = () => {
  const f = useCurrentFrame();
  const { fps } = useVideoConfig();
  return (
    <AbsoluteFill style={{ pointerEvents: "none" }}>
      <AbsoluteFill
        style={{
          background:
            "radial-gradient(ellipse at 50% 45%,transparent 35%,rgba(0,0,0,.42) 100%)",
        }}
      />
      {f < 55 * fps && (
        <svg
          width="100%"
          height="100%"
          style={{ position: "absolute", opacity: 0.025 }}
        >
          <filter id="grain">
            <feTurbulence
              type="fractalNoise"
              baseFrequency=".8"
              numOctaves={3}
              seed={Math.floor(f / 3) % 7}
            />
          </filter>
          <rect width="100%" height="100%" filter="url(#grain)" />
        </svg>
      )}
      <div
        style={{
          position: "absolute",
          top: 0,
          height: "10%",
          width: "100%",
          background: "#000",
        }}
      />
      <div
        style={{
          position: "absolute",
          bottom: 0,
          height: "10%",
          width: "100%",
          background: "#000",
        }}
      />
    </AbsoluteFill>
  );
};
const OpeningTitle = () => {
  const f = useCurrentFrame();
  const { fps } = useVideoConfig();
  return (
    <AbsoluteFill
      style={{
        justifyContent: "flex-end",
        padding: "0 220px 310px",
        color: "#e9e6df",
        opacity: interpolate(
          f,
          [0, 0.7 * fps, 3 * fps, 4 * fps],
          [0, 1, 1, 0],
          clamp,
        ),
      }}
    >
      <div style={{ fontSize: 28, letterSpacing: 10, marginBottom: 25 }}>
        ONE MINUTE
      </div>
      <div
        style={{ fontFamily: "Georgia,serif", fontSize: 108, letterSpacing: 5 }}
      >
        BEFORE THE FUTURE
      </div>
    </AbsoluteFill>
  );
};
const WhisperCue = () => (
  <AbsoluteFill
    style={{
      justifyContent: "flex-end",
      alignItems: "center",
      paddingBottom: 270,
      color: "#d6dcdb",
      fontFamily: "Georgia,serif",
      fontSize: 60,
      letterSpacing: 2,
    }}
  >
    Don’t look behind you.
  </AbsoluteFill>
);
const EndCard = () => {
  const f = useCurrentFrame();
  const { fps } = useVideoConfig();
  return (
    <AbsoluteFill
      style={{
        background: "black",
        color: "#d7d9d6",
        justifyContent: "center",
        alignItems: "center",
        fontFamily: "Arial,sans-serif",
        fontWeight: 300,
        fontSize: 72,
        letterSpacing: 12,
        opacity: interpolate(
          f,
          [0, 0.7 * fps, 3.5 * fps, 4 * fps],
          [0, 1, 1, 0],
          clamp,
        ),
      }}
    >
      THE FUTURE WAS NEVER YOURS.
    </AbsoluteFill>
  );
};

export const OneMinuteBeforeTheFuture = () => {
  const { fps } = useVideoConfig();
  return (
    <AbsoluteFill style={{ background: "black" }}>
      <Audio src={staticFile("film/sound-design.wav")} />
      <Track name="Film edit">
        <Sequence name="01 / Jakarta, midnight" durationInFrames={4 * fps}>
          <Shot image="city" seconds={4} endZoom={1.1} origin="82% 38%" />
          <OpeningTitle />
        </Sequence>
        <Sequence
          name="02 / The ordinary night"
          from={4 * fps}
          durationInFrames={3 * fps}
        >
          <Shot image="apartment" seconds={3} />
        </Sequence>
        <Sequence
          name="03 / Coffee and rain"
          from={7 * fps}
          durationInFrames={1.5 * fps}
        >
          <Shot
            image="apartment"
            seconds={1.5}
            zoom={2.1}
            endZoom={2.14}
            origin="20% 72%"
          />
        </Sequence>
        <Sequence
          name="04 / Midnight"
          from={8.5 * fps}
          durationInFrames={1.5 * fps}
        >
          <Laptop seconds={1.5} mode="clock" />
        </Sequence>
        <Sequence
          name="05 / The impossible message"
          from={10 * fps}
          durationInFrames={4 * fps}
        >
          <Laptop seconds={4} mode="message" count={60} />
        </Sequence>
        <Sequence
          name="06 / Recognition"
          from={14 * fps}
          durationInFrames={2 * fps}
        >
          <Shot image="portrait" seconds={2} endZoom={1.06} />
        </Sequence>
        <Sequence
          name="07 / Predicted impact"
          from={16 * fps}
          durationInFrames={1.5 * fps}
        >
          <Laptop seconds={1.5} feed="ceramic" count={54} />
        </Sequence>
        <Sequence
          name="08 / Still standing"
          from={17.5 * fps}
          durationInFrames={fps}
        >
          <Shot
            image="apartment"
            seconds={1}
            zoom={2.2}
            endZoom={2.2}
            origin="20% 72%"
          />
        </Sequence>
        <Sequence
          name="09 / The impact"
          from={18.5 * fps}
          durationInFrames={1.5 * fps}
        >
          <Shot image="ceramic" seconds={1.5} />
        </Sequence>
        <Sequence
          name="10 / Disbelief"
          from={20 * fps}
          durationInFrames={3 * fps}
        >
          <Shot image="portrait" seconds={3} zoom={1.04} endZoom={1.12} />
        </Sequence>
        <Sequence
          name="11 / Future light failure"
          from={23 * fps}
          durationInFrames={2 * fps}
        >
          <Laptop seconds={2} feed="apartment" count={40} flicker />
        </Sequence>
        <Sequence
          name="12 / Light failure"
          from={25 * fps}
          durationInFrames={2 * fps}
        >
          <Shot
            image="apartment"
            seconds={2}
            zoom={2.1}
            endZoom={2.15}
            origin="8% 40%"
            flicker
          />
        </Sequence>
        <Sequence
          name="13 / The shelf"
          from={27 * fps}
          durationInFrames={2 * fps}
        >
          <Shot
            image="apartment"
            seconds={2}
            zoom={2.7}
            endZoom={2.75}
            origin="67% 16%"
            dark={0.7}
          />
        </Sequence>
        <Sequence
          name="14 / A shadow predicted"
          from={29 * fps}
          durationInFrames={2 * fps}
        >
          <Laptop seconds={2} feed="warning" count={26} />
        </Sequence>
        <Sequence
          name="15 / Empty doorway"
          from={31 * fps}
          durationInFrames={2 * fps}
        >
          <Shot
            image="apartment"
            seconds={2}
            zoom={2.1}
            endZoom={2.15}
            origin="92% 45%"
            dark={0.55}
          />
        </Sequence>
        <Sequence
          name="16 / Blackout"
          from={33 * fps}
          durationInFrames={2 * fps}
        >
          <Shot
            image="portrait"
            seconds={2}
            dark={0.16}
            zoom={1.07}
            endZoom={1.1}
          />
        </Sequence>
        <Sequence
          name="17 / Twelve seconds"
          from={35 * fps}
          durationInFrames={4 * fps}
        >
          <Laptop seconds={4} feed="warning" count={12} endCount={9} />
        </Sequence>
        <Sequence
          name="18 / Nothing there"
          from={39 * fps}
          durationInFrames={3 * fps}
        >
          <Shot
            image="apartment"
            seconds={3}
            zoom={2.1}
            endZoom={2.14}
            origin="92% 45%"
            dark={0.5}
          />
        </Sequence>
        <Sequence
          name="19 / Future warning"
          from={42 * fps}
          durationInFrames={3 * fps}
        >
          <Laptop seconds={3} feed="warning" count={8} endCount={6} />
        </Sequence>
        <Sequence
          name="20 / Hold your breath"
          from={45 * fps}
          durationInFrames={3 * fps}
        >
          <Shot
            image="portrait"
            seconds={3}
            zoom={1.12}
            endZoom={1.22}
            dark={0.66}
          />
        </Sequence>
        <Sequence name="21 / Three" from={48 * fps} durationInFrames={fps}>
          <Laptop seconds={1} count={3} endCount={3} feed="warning" />
        </Sequence>
        <Sequence
          name="22 / One last look"
          from={49 * fps}
          durationInFrames={fps}
        >
          <Shot
            image="apartment"
            seconds={1}
            zoom={2.1}
            endZoom={2.1}
            origin="92% 45%"
            dark={0.45}
          />
        </Sequence>
        <Sequence
          name="23 / Two / whisper cue"
          from={50 * fps}
          durationInFrames={2 * fps}
        >
          <Laptop seconds={2} mode="message" count={2} endCount={2} />
          <WhisperCue />
        </Sequence>
        <Sequence name="24 / One" from={52 * fps} durationInFrames={fps}>
          <Shot
            image="portrait"
            seconds={1}
            zoom={2}
            endZoom={2.03}
            origin="61% 42%"
            dark={0.7}
          />
        </Sequence>
        <Sequence
          name="25 / Reflection"
          from={53 * fps}
          durationInFrames={2 * fps}
        >
          <Laptop seconds={2} mode="reflection" />
        </Sequence>
        <Sequence
          name="26 / One second of silence"
          from={55 * fps}
          durationInFrames={fps}
        >
          <AbsoluteFill style={{ background: "black" }} />
        </Sequence>
        <Sequence
          name="27 / The future was never yours"
          from={56 * fps}
          durationInFrames={4 * fps}
        >
          <EndCard />
        </Sequence>
      </Track>
      <Finishing />
    </AbsoluteFill>
  );
};
