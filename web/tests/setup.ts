import { cleanup } from "@testing-library/react";
import { afterEach, vi } from "vitest";
import { queryClient } from "../src/api/queryClient";
import { resetSession } from "../src/api/session";

// Each test starts with an empty page, a fresh tab and no cookies.
afterEach(() => {
  cleanup();
  resetSession();
  queryClient.clear();
  vi.unstubAllGlobals();
  document.cookie = "tx_csrf=; path=/; max-age=0";
  localStorage.clear();
  sessionStorage.clear();
});
