import { expect, vi } from "vitest";

/**
 * This file holds a fake API behind fetch. Each answer copies its shape from docs/openapi.yaml.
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

/** This function builds an answer in the shape of SignedIn. */
export function signedInAnswer(token: string): Response {
  document.cookie = `tx_csrf=${csrf}; path=/`;

  return Response.json({ access_token: token, expires_in: 900 });
}

/**
 * This function builds an answer in the shape of Problem. The answer holds problems when a field
 * failed.
 */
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

/** This function builds the answer for a dead chain. The API clears both cookies. */
export function deadChainAnswer(): Response {
  document.cookie = "tx_csrf=; path=/; max-age=0";

  return problemAnswer(401, "Sign in first.");
}

/** This function builds an answer in the shape of Account. */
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

/** This interface is one line in the shape of CartLine. */
export interface FakeLine {
  id: string;
  item: { id: string; name: string; price_cents: number };
  text: string;
  quantity: number;
}

/** This function builds an answer in the shape of Cart. It adds the total up like the API. */
export function cartAnswer(lines: FakeLine[] = []): Response {
  const delivery = lines.length === 0 ? 0 : 500;

  return Response.json({
    lines,
    delivery_cents: delivery,
    total_cents: lines.reduce(
      (sum, line) => sum + line.item.price_cents * line.quantity,
      delivery,
    ),
  });
}

/**
 * The header reads the cart and the account on every page. The cart is empty and the account is a
 * customer's unless a test says more.
 */
export function fakeApi() {
  const answers = new Map<string, Answer[]>();
  const defaults: Record<string, Answer> = {
    "GET /api/cart": () => cartAnswer(),
    "GET /api/me": () => accountAnswer(),
  };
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
    const next =
      (queue.length > 1 ? queue.shift() : queue[0]) ??
      defaults[`${request.method} ${path}`];

    if (next === undefined) {
      throw new Error(`The fake has no answer for ${request.method} ${path}.`);
    }

    return next(request);
  }

  vi.stubGlobal("fetch", vi.fn(fakeFetch));

  return {
    calls,
    /** This method adds answers for a route. They are used in order. The last one repeats. */
    on(route: string, ...answer: Answer[]): void {
      answers.set(route, [...(answers.get(route) ?? []), ...answer]);
    },
    /** This method gives the calls to one route. */
    to(route: string): Call[] {
      return calls.filter((call) => `${call.method} ${call.path}` === route);
    },
  };
}

/** This answer stands for a request that never gets an answer. The network is down. */
export const noNetwork: Answer = () => {
  throw new TypeError("Failed to fetch");
};

/**
 * This function makes an answer the test holds back. reply() waits until the request has
 * arrived. Then it answers.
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
