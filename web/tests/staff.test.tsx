import { QueryClientProvider } from "@tanstack/react-query";
import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createMemoryRouter, RouterProvider } from "react-router";
import { expect, test } from "vitest";
import { queryClient } from "../src/api/queryClient";
import { startSession } from "../src/api/session";
import { afterSignIn, fromPage } from "../src/components/form/forms";
import { routes } from "../src/routes";
import {
  accountAnswer,
  csrf,
  fakeApi,
  problemAnswer,
  signedInAnswer,
} from "./fakeApi";

function row(id: string, more: object = {}) {
  return {
    id,
    customer: `Customer ${id}`,
    status: "paid",
    step: null,
    ended_by: null,
    created_at: "2030-01-01T12:00:00+00:00",
    total_cents: 1700,
    ...more,
  };
}

function page(more: object = {}) {
  return {
    ...row("one"),
    customer: "Ana Demo",
    delivery_cents: 500,
    next_step: "making",
    lines: [
      { name: "Coaster", text: "Happy 30", quantity: 1, price_cents: 1200 },
    ],
    address: {
      name: "Robin Demo",
      street: "Test Street 1",
      postal_code: "10000",
      city: "Testville",
      country: "Testland",
      phone: "+1 555 0100",
    },
    steps: [
      { step: "ordered", at: "2030-01-01T12:00:00Z", by: "Ana Demo" },
      { step: "paid", at: "2030-01-01T12:01:00Z", by: null },
    ],
    ...more,
  };
}

async function signedInAs(role: "customer" | "staff" | "admin") {
  const api = fakeApi();
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
  api.on("GET /api/me", () => accountAnswer("Sam Demo", role));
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

test.each(["staff", "admin"] as const)(
  "%s gets the second bar",
  async (role) => {
    await signedInAs(role);
    open("/about");

    const bar = await screen.findByRole("navigation", { name: "Staff" });

    expect(
      within(bar).getByRole("link", { name: "Orders" }).getAttribute("href"),
    ).toBe("/staff/orders");
  },
);

test("a customer gets no second bar and no staff page", async () => {
  const api = await signedInAs("customer");

  for (const where of ["/staff/orders", "/staff/orders/one"]) {
    const router = open(where);
    expect(
      (await screen.findAllByText("There's nothing here."))[0],
    ).toBeDefined();
    // The tab says no more than it does at an address nobody knows.
    expect(document.title).toBe("TraceXact");
    router.dispose();
  }

  expect(screen.queryByRole("navigation", { name: "Staff" })).toBeNull();
  expect(api.to("GET /api/staff/orders")).toHaveLength(0);
});

test("a visitor signs in first and lands on the staff page", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/login", () => signedInAnswer("token-1"));
  api.on("GET /api/me", () => accountAnswer("Sam Demo", "staff"));
  api.on("GET /api/staff/orders", () =>
    Response.json({ items: [row("one")], more: false }),
  );
  await startSession();
  const router = open("/staff/orders?show=all");

  await userEvent.type(
    await screen.findByLabelText("Email"),
    "sam@example.test",
  );
  await userEvent.type(screen.getByLabelText("Password"), "correct horse");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));

  expect(await screen.findByText("Customer one")).toBeDefined();
  expect(router.state.location.pathname).toBe("/staff/orders");
  expect(router.state.location.search).toBe("?show=all");
});

test("a carried path leads only to one order or a staff page", () => {
  expect(afterSignIn(fromPage("/orders/one"))).toBe("/orders/one");
  expect(afterSignIn(fromPage("/staff/orders"))).toBe("/staff/orders");

  for (const path of ["//other.example/orders/", "https://other.example", ""]) {
    expect(afterSignIn(fromPage(path))).toBe("/account");
  }
});

test("the list shows each order and goes on behind the last one", async () => {
  const api = await signedInAs("staff");
  const asked: string[] = [];
  api.on("GET /api/staff/orders", (request) => {
    const query = new URL(request.url).searchParams;
    asked.push(query.toString());

    return query.has("after")
      ? Response.json({ items: [row("two", { step: "sent" })], more: false })
      : Response.json({ items: [row("one")], more: true });
  });
  open("/staff/orders");

  const first = await screen.findByRole("listitem");
  expect(first.textContent).toBe("1 January 2030PaidCustomer one17.00 EUR");
  expect(within(first).getByRole("link").getAttribute("href")).toBe(
    "/staff/orders/one",
  );

  await userEvent.click(screen.getByRole("button", { name: "More orders" }));

  expect(await screen.findByText("On its way")).toBeDefined();
  expect(screen.getAllByRole("listitem")).toHaveLength(2);
  expect(screen.queryByRole("button", { name: "More orders" })).toBeNull();
  expect(asked).toEqual(["show=to_do", "show=to_do&after=one"]);
});

test("All is a list of its own", async () => {
  const api = await signedInAs("staff");
  api.on("GET /api/staff/orders", (request) =>
    new URL(request.url).searchParams.get("show") === "all"
      ? Response.json({ items: [row("one", { status: "failed" })], more: true })
      : Response.json({ items: [], more: false }),
  );
  open("/staff/orders");

  expect(await screen.findByText("Nothing to do.")).toBeDefined();
  await userEvent.click(screen.getByRole("link", { name: "All" }));

  expect(await screen.findByText("Payment declined")).toBeDefined();
  expect(screen.getByRole("button", { name: "Older orders" })).toBeDefined();
  expect(
    screen.getByRole("link", { name: "All" }).getAttribute("aria-current"),
  ).toBe("page");
});

test("a step asks once before it moves the order", async () => {
  const api = await signedInAs("staff");
  api.on("GET /api/staff/orders/one", () => Response.json(page()));
  api.on("POST /api/staff/orders/one/step", () =>
    Response.json(
      page({
        step: "making",
        next_step: "sent",
        steps: [{ step: "making", at: "2030-01-01T12:02:00Z", by: "Sam Demo" }],
      }),
    ),
  );
  open("/staff/orders/one");

  await userEvent.click(
    await screen.findByRole("button", { name: "Start making it" }),
  );
  expect(
    screen.getByText("Start making it? You can't take it back."),
  ).toBeDefined();
  expect(
    screen.getByRole("group", {
      name: "Start making it? You can't take it back.",
    }),
  ).toBeDefined();
  expect(document.activeElement).toBe(
    screen.getByRole("button", { name: "No" }),
  );

  await userEvent.click(screen.getByRole("button", { name: "No" }));
  expect(api.to("POST /api/staff/orders/one/step")).toHaveLength(0);

  await userEvent.click(
    screen.getByRole("button", { name: "Start making it" }),
  );
  await userEvent.click(screen.getByRole("button", { name: "Yes" }));

  expect(await screen.findByRole("button", { name: "Send it" })).toBeDefined();
  expect(screen.getByRole("listitem").textContent).toBe(
    "1 January 2030, 21:02Being madeSam Demo",
  );
  const calls = api.to("POST /api/staff/orders/one/step");
  expect(calls.map((call) => call.body)).toEqual(['{"step":"making"}']);
});

test("someone else's step shows the line and the order as it is now", async () => {
  const api = await signedInAs("staff");
  api.on(
    "GET /api/staff/orders/one",
    () => Response.json(page()),
    () => Response.json(page({ step: "making", next_step: "sent" })),
  );
  api.on("POST /api/staff/orders/one/step", () =>
    problemAnswer(409, "This order is at another step now."),
  );
  open("/staff/orders/one");

  await userEvent.click(
    await screen.findByRole("button", { name: "Start making it" }),
  );
  await userEvent.click(screen.getByRole("button", { name: "Yes" }));

  expect(await screen.findByRole("button", { name: "Send it" })).toBeDefined();
  expect(screen.getByText("This order is at another step now.")).toBeDefined();
});

test.each([
  ["Delivered", { step: "delivered" }],
  ["Waiting for payment", { status: "pending" }],
])("an order that reads %s has no button", async (words, more) => {
  const api = await signedInAs("staff");
  api.on("GET /api/staff/orders/one", () =>
    Response.json(page({ ...more, next_step: null })),
  );
  open("/staff/orders/one");

  expect(await screen.findByText(words)).toBeDefined();
  expect(screen.queryByRole("button")).toBeNull();
  expect(screen.getByRole("heading").textContent).toBe("Order by Ana Demo");
});

test("an unknown order shows the not-found text under the plain title", async () => {
  const api = await signedInAs("staff");
  api.on("GET /api/staff/orders/one", () =>
    problemAnswer(404, "There's nothing here."),
  );
  open("/staff/orders/one");

  expect(await screen.findByText("There's nothing here.")).toBeDefined();
  expect(document.title).toBe("TraceXact");
});

test("an empty list that can't be read again says why", async () => {
  const api = await signedInAs("staff");
  api.on(
    "GET /api/staff/orders",
    () => Response.json({ items: [], more: false }),
    () => problemAnswer(429, "Too many tries."),
  );
  const router = open("/staff/orders");
  await screen.findByText("Nothing to do.");

  await router.navigate("/about");
  await screen.findByRole("heading", { name: "About" });
  await router.navigate("/staff/orders");

  expect(await screen.findByText("Too many tries.")).toBeDefined();
  expect(screen.queryByText("Nothing to do.")).toBeNull();
});

test("an older answer never overwrites a step", async () => {
  const api = await signedInAs("staff");
  let answerLate: (response: Response) => void = () => undefined;
  api.on(
    "GET /api/staff/orders/one",
    () => Response.json(page()),
    () =>
      new Promise<Response>((resolve) => {
        answerLate = resolve;
      }),
  );
  api.on("POST /api/staff/orders/one/step", () =>
    Response.json(page({ step: "making", next_step: "sent" })),
  );
  const router = open("/staff/orders/one");
  await screen.findByRole("button", { name: "Start making it" });
  await router.navigate("/about");
  await screen.findByRole("heading", { name: "About" });
  await router.navigate("/staff/orders/one");

  await userEvent.click(
    await screen.findByRole("button", { name: "Start making it" }),
  );
  expect(api.to("GET /api/staff/orders/one")).toHaveLength(2);
  await userEvent.click(screen.getByRole("button", { name: "Yes" }));
  await screen.findByRole("button", { name: "Send it" });
  answerLate(Response.json(page()));
  await new Promise((resolve) => setTimeout(resolve, 20));

  expect(screen.getByRole("button", { name: "Send it" })).toBeDefined();
});

test("a refused step asks for the role again", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
  api.on(
    "GET /api/me",
    () => accountAnswer("Sam Demo", "staff"),
    () => accountAnswer("Sam Demo", "customer"),
  );
  api.on("GET /api/staff/orders/one", () => Response.json(page()));
  api.on("POST /api/staff/orders/one/step", () =>
    problemAnswer(403, "Your account can't do that."),
  );
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await startSession();
  open("/staff/orders/one");

  await userEvent.click(
    await screen.findByRole("button", { name: "Start making it" }),
  );
  await userEvent.click(screen.getByRole("button", { name: "Yes" }));

  expect(await screen.findByText("There's nothing here.")).toBeDefined();
  expect(screen.queryByRole("navigation", { name: "Staff" })).toBeNull();
});
