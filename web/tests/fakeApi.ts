import { expect, vi } from "vitest";

/**
 * A fake API behind fetch. Each answer copies its shape from docs/openapi.yaml.
 * The fake also plays the browser's part for tx_csrf. The refresh cookie is HttpOnly. It never
 * reaches a page. The fake keeps it to itself.
 */

type Answer = (request: Request) => Response | Promise<Response>;

export interface Call {
  method: string;
  path: string;
  headers: Headers;
  body: string;
}

export const csrf = "csrf-token-from-the-api";

/** The shape of SignedIn. */
export function signedInAnswer(token: string): Response {
  document.cookie = `tx_csrf=${csrf}; path=/`;

  return Response.json({ access_token: token, expires_in: 900 });
}

/** The shape of Problem. It holds problems when a field failed. */
export function problemAnswer(
  status: number,
  title: string,
  problems?: { field: string; code: string; detail: string }[],
): Response {
  return Response.json(
    {
      type: "about:blank",
      title,
      status,
      ...(problems === undefined ? {} : { problems }),
    },
    { status, headers: { "Content-Type": "application/problem+json" } },
  );
}

/** A dead chain. The API clears both cookies. */
export function deadChainAnswer(): Response {
  document.cookie = "tx_csrf=; path=/; max-age=0";

  return problemAnswer(401, "Sign in first.");
}

/** The shape of Account. */
export function accountAnswer(
  name = "Casey Demo",
  role: "customer" | "staff" | "admin" = "customer",
): Response {
  return Response.json({
    id: "0192f0a0-0000-7000-8000-000000000001",
    email: "casey@example.test",
    name,
    role,
  });
}

export function fakeApi() {
  const answers = new Map<string, Answer[]>();
  const calls: Call[] = [];

  async function fakeFetch(
    input: RequestInfo | URL,
    init?: RequestInit,
  ): Promise<Response> {
    const url =
      typeof input === "string"
        ? input
        : input instanceof URL
          ? input.href
          : input.url;
    const request = new Request(new URL(url, "http://localhost:8080"), init);
    const path = new URL(request.url).pathname;
    calls.push({
      method: request.method,
      path,
      headers: request.headers,
      body: await request.clone().text(),
    });

    const queue = answers.get(`${request.method} ${path}`) ?? [];
    const next = queue.length > 1 ? queue.shift() : queue[0];

    if (next === undefined) {
      throw new Error(`The fake has no answer for ${request.method} ${path}.`);
    }

    return next(request);
  }

  vi.stubGlobal("fetch", vi.fn(fakeFetch));

  return {
    calls,
    /** Adds answers for a route. They are used in order. The last one repeats. */
    on(route: string, ...answer: Answer[]): void {
      answers.set(route, [...(answers.get(route) ?? []), ...answer]);
    },
    /** The calls to one route. */
    to(route: string): Call[] {
      return calls.filter((call) => `${call.method} ${call.path}` === route);
    },
  };
}

/** A request that never gets an answer. The network is down. */
export const noNetwork: Answer = () => {
  throw new TypeError("Failed to fetch");
};

/**
 * An answer the test holds back. reply() waits until the request has arrived. Then it answers.
 */
export function heldAnswer() {
  let resolve: ((response: Response) => void) | null = null;
  const answer: Answer = () =>
    new Promise<Response>((done) => {
      resolve = done;
    });

  return {
    answer,
    async reply(response: Response): Promise<void> {
      await vi.waitFor(() => {
        expect(resolve).not.toBeNull();
      });
      resolve?.(response);
    },
  };
}
