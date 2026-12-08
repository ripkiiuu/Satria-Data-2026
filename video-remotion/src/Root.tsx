import { Composition } from "remotion";
import { OneMinuteBeforeTheFuture } from "./Composition";
export const RemotionRoot = () => (
  <Composition
    id="OneMinuteBeforeTheFuture"
    component={OneMinuteBeforeTheFuture}
    durationInFrames={1440}
    fps={24}
    width={3840}
    height={2160}
  />
);
