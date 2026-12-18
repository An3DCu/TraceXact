import { failureLine } from "../api/problem";

/**
 * This component is what a page shows while its data loads or after it failed. The API's own
 * title wins.
 */
export function Waiting({ error }: { error: unknown }) {
  return <p>{error === null ? "Loading" : failureLine(error)}</p>;
}
