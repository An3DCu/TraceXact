import { QueryClientProvider } from "@tanstack/react-query";
import { act, render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createMemoryRouter, RouterProvider } from "react-router";
import { expect, test, vi } from "vitest";
import { queryClient } from "../src/api/queryClient";
import { startSession } from "../src/api/session";
import { formatDate } from "../src/format";
import { routes } from "../src/routes";
import {
  accountAnswer,
  csrf,
  fakeApi,
  problemAnswer,
  signedInAnswer,
} from "./fakeApi";

function order(status = "paid", more: object = {}) {
  return {
    id: `order-${status}`,
    status,
    step: null,
    ended_by: null,
    created_at: "2030-01-01T12:00:00+00:00",
    lines: [
      { name: "Coaster", text: "Happy 30", quantity: 2, price_cents: 1200 },
    ],
    delivery_cents: 500,
    total_cents: 2900,
    payment_url: null,
    ...more,
  };
}

async function customer(...orders: object[]) {
  const api = fakeApi();
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
  api.on("GET /api/orders", () => Response.json({ items: orders }));
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await startSession();

  return api;
}

function open(where: string) {
  const router = createMemoryRouter(routes, { initialEntries: [where] });
  render(
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
    </QueryClientProvider>,
  );

  return router;
}

test("an order shows its date, status, lines and amounts", async () => {
  await customer(order());
  open("/orders");

  const box = await screen.findByRole("listitem");

  expect(within(box).getByText("1 January 2030")).toBeDefined();
  expect(within(box).getByText("Paid")).toBeDefined();
  expect(
    Array.from(box.querySelectorAll("dl > *")).map((part) => part.textContent),
  ).toEqual([
    'Coaster "Happy 30" x2',
    "24.00 EUR",
    "Delivery",
    "5.00 EUR",
    "Total",
    "29.00 EUR",
  ]);
  expect(
    within(box)
      .getAllByRole("link")
      .map((link) => [link.textContent, link.getAttribute("href")]),
  ).toEqual([["1 January 2030", "/orders/order-paid"]]);
});

test("each state reads as a phrase and the list keeps the API's sequence", async () => {
  const states: [string, object, string][] = [
    ["pending", {}, "Waiting for payment"],
    ["paid", {}, "Paid"],
    ["paid", { step: "making" }, "Being made"],
    ["paid", { step: "sent" }, "On its way"],
    ["paid", { step: "delivered" }, "Delivered"],
    ["failed", {}, "Payment declined"],
    ["expired", { ended_by: "time" }, "Payment timed out"],
    ["expired", { ended_by: "newer_order" }, "Replaced by a newer order"],
    ["expired", { ended_by: "no_page" }, "The payment page didn't open"],
    ["expired", {}, "Payment timed out"],
  ];
  await customer(
    ...states.map(([status, more], place) =>
      order(status, { ...more, id: `order-${String(place)}` }),
    ),
  );
  open("/orders");

  const boxes = await screen.findAllByRole("listitem");

  expect(boxes.map((box) => box.querySelectorAll("p")[1]?.textContent)).toEqual(
    states.map(([, , words]) => words),
  );
});

const address = {
  name: "Robin Demo",
  street: "Test Street 1",
  postal_code: "10000",
  city: "Testville",
  country: "Testland",
  phone: "+1 555 0100",
};

test("one order shows its timeline, its lines and its address", async () => {
  const api = await customer();
  api.on("GET /api/orders/order-paid", () =>
    Response.json(
      order("paid", {
        step: "making",
        address,
        steps: [
          { step: "ordered", at: "2029-12-31T15:05:00Z" },
          { step: "paid", at: "2029-12-31T15:06:00Z" },
          { step: "making", at: "2030-01-01T01:12:00Z" },
        ],
      }),
    ),
  );
  open("/orders/order-paid");

  const lines = await screen.findAllByRole("listitem");

  // The tests run in Tokyo. It is nine hours ahead.
  expect(lines.map((line) => line.textContent)).toEqual([
    "1 January 2030, 00:05Ordered",
    "1 January 2030, 00:06Paid",
    "1 January 2030, 10:12Being made",
  ]);
  const main = screen.getByRole("main").textContent;
  expect(main).toContain('Coaster "Happy 30" x2');
  expect(main).toContain("29.00 EUR");
  expect(main).toContain("10000 Testville, Testland");
  expect(
    screen.getByRole("link", { name: "All your orders" }).getAttribute("href"),
  ).toBe("/orders");
});

test("another account's order shows the not-found text", async () => {
  const api = await customer();
  api.on("GET /api/orders/other", () =>
    problemAnswer(404, "There's nothing here."),
  );
  open("/orders/other");

  expect(await screen.findByText("Back to the catalog")).toBeDefined();
  expect(document.title).toBe("TraceXact");
});

test("a visitor signs in first and lands on the order", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/login", () => signedInAnswer("token-1"));
  api.on("GET /api/orders/order-paid", () =>
    Response.json(order("paid", { address, steps: [] })),
  );
  await startSession();
  const router = open("/orders/order-paid");

  await signIn();

  expect(await screen.findByText("Robin Demo", { exact: false })).toBeDefined();
  expect(router.state.location.pathname).toBe("/orders/order-paid");
});

async function signIn() {
  await userEvent.type(
    await screen.findByLabelText("Email"),
    "casey@example.test",
  );
  await userEvent.type(screen.getByLabelText("Password"), "correct horse");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));
}

test("a pending order leads to its payment inside the app", async () => {
  const id = "01a2b2f8-ccdb-7f0e-b2fe-722b2d8a6c25";
  const api = await customer(
    order("pending", { payment_url: `${window.location.origin}/pay/${id}` }),
  );
  api.on(`GET /api/payments/mock/${id}`, () =>
    problemAnswer(404, "There's nothing here."),
  );
  const router = open("/orders");

  await userEvent.click(
    await screen.findByRole("link", { name: "Go to payment" }),
  );

  expect(router.state.location.pathname).toBe(`/pay/${id}`);
});

test("a payment page outside the app keeps its address", async () => {
  const page = "https://pay.example.test/1";
  await customer(order("pending", { payment_url: page }));
  open("/orders");

  const link = await screen.findByRole("link", { name: "Go to payment" });

  expect(link.getAttribute("href")).toBe(page);
});

test("a date follows the visitor's own time zone", () => {
  // The tests run in Tokyo. It is five past midnight there.
  expect(formatDate(new Date("2029-12-31T15:05:00Z"))).toBe("1 January 2030");
});

test("a customer without orders sees the way to the catalog", async () => {
  await customer();
  open("/orders");

  expect(await screen.findByText(/You haven't ordered yet\./)).toBeDefined();
  expect(
    screen.getByRole("link", { name: "See the catalog" }).getAttribute("href"),
  ).toBe("/catalog");
});

test("orders that can't be read show the API's line", async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true });

  try {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
    api.on("GET /api/orders", () =>
      problemAnswer(500, "Something went wrong on our side."),
    );
    document.cookie = `tx_csrf=${csrf}; path=/`;
    await startSession();
    open("/orders");

    // The app tries a 500 twice more first.
    expect(await screen.findByText("Loading")).toBeDefined();
    await act(async () => {
      await vi.advanceTimersByTimeAsync(3500);
    });

    expect(
      await screen.findByText("Something went wrong on our side."),
    ).toBeDefined();
  } finally {
    vi.useRealTimers();
  }
});

test("a visitor signs in first and lands on the orders", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/login", () => signedInAnswer("token-1"));
  api.on("GET /api/orders", () => Response.json({ items: [order()] }));
  await startSession();
  const router = open("/orders");

  await userEvent.type(
    await screen.findByLabelText("Email"),
    "casey@example.test",
  );
  await userEvent.type(screen.getByLabelText("Password"), "correct horse");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));

  expect(await screen.findByText("1 January 2030")).toBeDefined();
  expect(router.state.location.pathname).toBe("/orders");
});

test("the next account never sees the last one's orders", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
  // The second account's orders never arrive. Anything on the page would be the first one's.
  api.on("GET /api/orders", (request) =>
    request.headers.get("Authorization") === "Bearer token-1"
      ? Response.json({ items: [order()] })
      : new Promise<Response>(() => undefined),
  );
  api.on("GET /api/me", () => accountAnswer());
  api.on("POST /api/auth/logout", () => new Response(null, { status: 204 }));
  api.on("POST /api/auth/login", () => signedInAnswer("token-2"));
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await startSession();
  const router = open("/orders");
  await screen.findByText("1 January 2030");
  await router.navigate("/account");
  await userEvent.click(
    await screen.findByRole("button", { name: "Sign out" }),
  );
  await screen.findByRole("link", { name: "Sign in" });

  await router.navigate("/orders");
  await userEvent.type(
    await screen.findByLabelText("Email"),
    "robin@example.test",
  );
  await userEvent.type(screen.getByLabelText("Password"), "correct horse");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));

  expect(
    await screen.findByRole("heading", { name: "Your orders" }),
  ).toBeDefined();
  expect(screen.queryByText("1 January 2030")).toBeNull();
  expect(api.to("GET /api/orders")).toHaveLength(2);
});

test.each([
  ["/account", "Your orders"],
  ["/thanks", "See your orders"],
])("%s links to the orders", async (page, name) => {
  const api = await customer();
  api.on("GET /api/me", () => accountAnswer());
  open(page);

  const link = await screen.findByRole("link", { name });

  expect(link.getAttribute("href")).toBe("/orders");
});
