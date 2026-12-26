import { inject } from "vitest";

// vite.config.ts reads these files of the repo and hands them to the tests as text.
declare module "vitest" {
  export interface ProvidedContext {
    seed: string;
    spec: string;
    engravingCases: string;
  }
}

export const seed = inject("seed");
export const spec = inject("spec");
export const engravingCases = JSON.parse(inject("engravingCases")) as {
  name: string;
  sent: string;
  stored: string | null;
  problem: string | null;
}[];
