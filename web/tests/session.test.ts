import { describe, expect, test, vi } from "vitest";
import { fetchMe } from "../src/api/account";
import { ApiError, NoAnswer, RefreshFailed } from "../src/api/problem";
import { queryClient, shouldRetry } from "../src/api/queryClient";
import {
  currentState,
  currentToken,
  refresh,
  signedOut,
  startSession,
} from "../src/api/session";
import {
  accountAnswer,
  csrf,
  deadChainAnswer,
  fakeApi,
  noNetwork,
  problemAnswer,
  signedInAnswer,
} from "./fakeApi";

function withCsrfCookie(): void {
  document.cookie = `tx_csrf=${csrf}; path=/`;
}

describe("a page load", () => {
  test("without tx_csrf signs out and sends nothing", async () => {
    const api = fakeApi();

    expect(await startSession()).toBe("signedOut");
    expect(api.calls).toEqual([]);
  });

  test("with tx_csrf swaps the cookie for an access token", async () => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
    withCsrfCookie();

    expect(await startSession()).toBe("signedIn");
    expect(currentToken()).toBe("token-1");
    expect(
      api.to("POST /api/auth/refresh")[0]?.headers.get("X-CSRF-Token"),
    ).toBe(csrf);
  });

  test("a dead chain signs out", async () => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", deadChainAnswer);
    withCsrfCookie();

    expect(await startSession()).toBe("signedOut");
    expect(document.cookie).not.toContain("tx_csrf=");
  });

  test.each([
    ["a 429", () => problemAnswer(429, "Too many tries.")],
    ["a 500", () => problemAnswer(500, "Something went wrong on our side.")],
    ["no network", noNetwork],
  ])(
    "%s keeps the cookie and says the shop can't be reached",
    async (_, answer) => {
      const api = fakeApi();
      api.on("POST /api/auth/refresh", answer);
      withCsrfCookie();

      expect(await startSession()).toBe("unreachable");
      expect(document.cookie).toContain(`tx_csrf=${csrf}`);
    },
  );
});

describe("refresh", () => {
  test("a 403 signs the tab out", async () => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () =>
      problemAnswer(403, "This request didn't come from the shop."),
    );
    withCsrfCookie();

    expect(await refresh()).toBe("ended");
    expect(currentState()).toBe("signedOut");
  });

  test("a 200 without a token settles as unreachable", async () => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () => new Response("<html></html>"));
    withCsrfCookie();

    expect(await startSession()).toBe("unreachable");
  });

  test("a lock that fails settles as unreachable", async () => {
    Object.defineProperty(navigator, "locks", {
      value: { request: () => Promise.reject(new Error("no lock")) },
      configurable: true,
    });

    try {
      fakeApi();
      withCsrfCookie();

      expect(await startSession()).toBe("unreachable");
    } finally {
      Reflect.deleteProperty(navigator, "locks");
    }
  });

  test("two callers at once share one request", async () => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
    withCsrfCookie();

    const [first, second] = await Promise.all([refresh(), refresh()]);

    expect([first, second]).toEqual(["refreshed", "refreshed"]);
    expect(api.to("POST /api/auth/refresh")).toHaveLength(1);
  });

  test("runs inside the shared browser lock when there is one", async () => {
    const names: string[] = [];
    const locks = {
      request: (name: string, work: () => Promise<unknown>) => {
        names.push(name);
        return work();
      },
    };
    Object.defineProperty(navigator, "locks", {
      value: locks,
      configurable: true,
    });

    try {
      const api = fakeApi();
      api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
      withCsrfCookie();

      await refresh();

      expect(names).toEqual(["tracexact-refresh"]);
    } finally {
      Reflect.deleteProperty(navigator, "locks");
    }
  });

  test("a 429 on a later refresh leaves the tab signed in", async () => {
    const api = fakeApi();
    api.on(
      "POST /api/auth/refresh",
      () => signedInAnswer("token-1"),
      () => problemAnswer(429, "Too many tries."),
    );
    withCsrfCookie();
    await startSession();

    expect(await refresh()).toBe("failed");
    expect(currentState()).toBe("signedIn");
    expect(currentToken()).toBe("token-1");
  });
});

describe("a signed-in request", () => {
  test("sends the token in the Authorization header", async () => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
    api.on("GET /api/me", () => accountAnswer());
    withCsrfCookie();
    await startSession();

    await fetchMe();

    expect(api.to("GET /api/me")[0]?.headers.get("Authorization")).toBe(
      "Bearer token-1",
    );
  });

  test("a 401 gets one refresh and one retry", async () => {
    const api = fakeApi();
    api.on(
      "POST /api/auth/refresh",
      () => signedInAnswer("token-1"),
      () => signedInAnswer("token-2"),
    );
    api.on(
      "GET /api/me",
      () => problemAnswer(401, "Sign in first."),
      () => accountAnswer(),
    );
    withCsrfCookie();
    await startSession();

    const account = await fetchMe();

    expect(account.name).toBe("Casey Demo");
    expect(api.calls.map((call) => `${call.method} ${call.path}`)).toEqual([
      "POST /api/auth/refresh",
      "GET /api/me",
      "POST /api/auth/refresh",
      "GET /api/me",
    ]);
    expect(api.to("GET /api/me")[1]?.headers.get("Authorization")).toBe(
      "Bearer token-2",
    );
  });
});

describe("a 401 that a refresh can't fix", () => {
  test("a refresh with no usable answer stops after one request", async () => {
    const api = fakeApi();
    api.on(
      "POST /api/auth/refresh",
      () => signedInAnswer("token-1"),
      () => problemAnswer(429, "Too many tries."),
    );
    api.on("GET /api/me", () => problemAnswer(401, "Sign in first."));
    withCsrfCookie();
    await startSession();

    await expect(fetchMe()).rejects.toBeInstanceOf(RefreshFailed);
    expect(api.to("GET /api/me")).toHaveLength(1);
    expect(currentState()).toBe("signedIn");
  });

  test("a second 401 after the retry stops there", async () => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
    api.on("GET /api/me", () => problemAnswer(401, "Sign in first."));
    withCsrfCookie();
    await startSession();

    await expect(fetchMe()).rejects.toMatchObject({ status: 401 });
    expect(api.to("GET /api/me")).toHaveLength(2);
    expect(api.to("POST /api/auth/refresh")).toHaveLength(2);
  });
});

describe("other tabs", () => {
  test("a sign-in in another tab empties this tab's cache and refreshes", async () => {
    const api = fakeApi();
    api.on(
      "POST /api/auth/refresh",
      () => signedInAnswer("token-1"),
      () => signedInAnswer("token-2"),
    );
    withCsrfCookie();
    await startSession();
    queryClient.setQueryData(["account", "me"], { name: "The first account" });
    const otherTab = new BroadcastChannel("tracexact-session");

    otherTab.postMessage("signed-in");

    await vi.waitFor(() => {
      expect(currentToken()).toBe("token-2");
    });
    expect(queryClient.getQueryData(["account", "me"])).toBeUndefined();
    otherTab.close();
  });

  test("a sign-out in another tab drops this tab's token", async () => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
    withCsrfCookie();
    await startSession();
    const otherTab = new BroadcastChannel("tracexact-session");

    otherTab.postMessage("signed-out");

    await vi.waitFor(() => {
      expect(currentState()).toBe("signedOut");
    });
    expect(currentToken()).toBeNull();
    otherTab.close();
  });
});

describe("what a sign-out forgets", () => {
  test("every key but the shop's goes", async () => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
    withCsrfCookie();
    await startSession();
    queryClient.setQueryData(["shop", "catalog"], ["kept"]);
    queryClient.setQueryData(["account", "me"], { name: "Casey" });
    queryClient.setQueryData(["orders"], ["a key that forgot its prefix"]);

    signedOut();

    expect(queryClient.getQueryData(["shop", "catalog"])).toEqual(["kept"]);
    expect(queryClient.getQueryData(["account", "me"])).toBeUndefined();
    expect(queryClient.getQueryData(["orders"])).toBeUndefined();
  });

  test("every mutation goes, a long-kept one included", async () => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
    withCsrfCookie();
    await startSession();
    await queryClient
      .getMutationCache()
      .build(queryClient, {
        mutationFn: (fields: { password: string }) => Promise.resolve(fields),
        gcTime: Infinity,
      })
      .execute({ password: "a long enough password" });
    expect(queryClient.getMutationCache().getAll()).toHaveLength(1);

    signedOut();

    expect(queryClient.getMutationCache().getAll()).toEqual([]);
  });
});

describe("query retries", () => {
  test("an answer stays fresh for 5 minutes", () => {
    expect(queryClient.getDefaultOptions().queries?.staleTime).toBe(
      5 * 60 * 1000,
    );
  });

  const failures: [string, Error, boolean][] = [
    ["no answer", new NoAnswer(), true],
    ["a 500", new ApiError(500, null, []), true],
    ["a 502 from nginx", new ApiError(502, null, []), true],
    ["a 400", new ApiError(400, "Some fields need a second look.", []), false],
    ["a 401", new ApiError(401, "Sign in first.", []), false],
    ["a 429", new ApiError(429, "Too many tries.", []), false],
    ["a refresh with no usable answer", new RefreshFailed(), false],
  ];

  test.each(failures)("%s retries: %s", (_, error, retries) => {
    expect(shouldRetry(0, error)).toBe(retries);
  });

  test("a retryable failure stops after two retries", () => {
    const error = new NoAnswer();

    expect([0, 1, 2].map((count) => shouldRetry(count, error))).toEqual([
      true,
      true,
      false,
    ]);
  });
});
