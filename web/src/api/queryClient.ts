import { QueryClient } from "@tanstack/react-query";
import { ApiError, NoAnswer } from "./problem";

const fiveMinutes = 5 * 60 * 1000;

/**
 * A query retries only when no answer came or the API failed on its side. A 4xx never retries.
 */
export function shouldRetry(failureCount: number, error: unknown): boolean {
  const retryable =
    error instanceof NoAnswer ||
    (error instanceof ApiError && error.status >= 500);

  return retryable && failureCount < 2;
}

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: { staleTime: fiveMinutes, retry: shouldRetry },
  },
});
