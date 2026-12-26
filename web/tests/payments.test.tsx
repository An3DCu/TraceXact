import { QueryClientProvider } from "@tanstack/react-query";
import { act, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createMemoryRouter, RouterProvider } from "react-router";
import { beforeEach, expect, test, vi } from "vitest";
import { queryClient } from "../src/api/queryClient";
import { startSession } from "../src/api/session";
import { leave } from "../src/pages/checkout/leave";
import { routes } from "../src/routes";
import {
  accountAnswer,
  cartAnswer,
  csrf,
  fakeApi,
  heldAnswer,
  noNetwork,
  problemAnswer,
  signedInAnswer,
} from "./fakeApi";

vi.mock("../src/pages/checkout/leave", () => ({ leave: vi.fn() }));

beforeEach(() => {
  vi.mocked(leave).mockClear();
});

const id = "01a2b2f8-ccdb-7f0e-b2fe-722b2d8a6c25";
const path = `/api/payments/mock/${id}`;
const line = {
  id: "line-1",
  item: {
    id: "01a27b6f-ed01-7e3b-b15b-842ca7b32ff6",
    name: "Coaster",
    price_cents: 1200,
  },
  text: "Happy 30",
  quantity: 2,
};
const address = {
  name: "Casey Demo",
  street: "1 Test Street",
  postal_code: "00000",
  city: "Testville",
  country: "Testland",
  phone: "+1 555 0100",
};
const labels = [
  ["name", "Name", "name"],
  ["street", "Street", "address-line1"],
  ["postal_code", "Postal code", "postal-code"],
  ["city", "City", "address-level2"],
  ["country", "Country", "country-name"],
  ["phone", "Phone", "tel"],
] as const;

function payment(status = "pending"): Response {
  return Response.json({
    id,
    status,
    lines: [
      { name: "Coaster", text: "Happy 30", quantity: 2, price_cents: 1200 },
    ],
    delivery_cents: 500,
    total_cents: 2900,
    expires_at: "2030-01-01T12:30:00+00:00",
  });
}

async function customer() {
  const api = fakeApi();
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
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

async function fillAddress() {
  for (const [field, label] of labels) {
    await userEvent.type(await screen.findByLabelText(label), address[field]);
  }

  await userEvent.click(
    screen.getByRole("button", { name: "Continue to payment" }),
  );
}

test("a customer's cart leads to the address form", async () => {
  const api = await customer();
  api.on("GET /api/cart", () => cartAnswer([line]));
  open("/cart");

  await userEvent.click(
    await screen.findByRole("link", { name: "Continue to delivery" }),
  );

  expect(
    await screen.findByRole("heading", { name: "Where should it go?" }),
  ).toBeDefined();

  for (const [, label, saved] of labels) {
    expect(screen.getByLabelText(label).getAttribute("autocomplete")).toBe(
      saved,
    );
  }
});

test("a guest's cart has no way to the address form", async () => {
  const api = fakeApi();
  api.on("GET /api/catalog", () =>
    Response.json({
      items: [{ ...line.item, material: "wood", description: "" }],
    }),
  );
  localStorage.setItem(
    "tx_guest_cart",
    JSON.stringify([{ item_id: line.item.id, text: "Happy 30", quantity: 1 }]),
  );
  await startSession();
  open("/cart");

  expect(await screen.findByText(/to check out/)).toBeDefined();
  expect(screen.queryByText("Continue to delivery")).toBeNull();
});

test("the address goes to the API and the mock's page opens in the app", async () => {
  const api = await customer();
  api.on("GET /api/cart", () => cartAnswer([line]));
  api.on("POST /api/checkout", () =>
    Response.json(
      {
        order_id: "order-1",
        payment_url: `${window.location.origin}/pay/${id}`,
      },
      { status: 201 },
    ),
  );
  api.on(`GET ${path}`, () => payment());
  const router = open("/checkout");

  await fillAddress();

  expect(
    await screen.findByRole("heading", { name: "TraceXact test payment" }),
  ).toBeDefined();
  expect(router.state.location.pathname).toBe(`/pay/${id}`);
  expect(JSON.parse(api.to("POST /api/checkout")[0]?.body ?? "")).toEqual(
    address,
  );
  expect(leave).not.toHaveBeenCalled();
});

test("another provider's page opens outside the app", async () => {
  const api = await customer();
  api.on("GET /api/cart", () => cartAnswer([line]));
  api.on("POST /api/checkout", () =>
    Response.json(
      {
        order_id: "order-1",
        payment_url: "https://checkout.stripe.com/c/pay/cs_test_1",
      },
      { status: 201 },
    ),
  );
  open("/checkout");

  await fillAddress();

  await waitFor(() => {
    expect(leave).toHaveBeenCalledWith(
      "https://checkout.stripe.com/c/pay/cs_test_1",
    );
  });
});

test("each wrong field gets its line under it", async () => {
  const api = await customer();
  api.on("GET /api/cart", () => cartAnswer([line]));
  api.on("POST /api/checkout", () =>
    problemAnswer(
      400,
      "Some fields need a second look.",
      labels.map(([field, label]) => ({
        field,
        code: "missing",
        detail: `Write ${label}.`,
      })),
    ),
  );
  open("/checkout");
  await screen.findByLabelText("Name");

  await userEvent.click(
    screen.getByRole("button", { name: "Continue to payment" }),
  );

  for (const [, label] of labels) {
    const problem = await screen.findByText(`Write ${label}.`);
    expect(screen.getByLabelText(label).getAttribute("aria-describedby")).toBe(
      problem.id,
    );
  }
});

test("a payment page that can't open shows the API's line and keeps the address", async () => {
  const api = await customer();
  const words = "The payment page can't be opened. Try again in a moment.";
  api.on("GET /api/cart", () => cartAnswer([line]));
  api.on("POST /api/checkout", () => problemAnswer(503, words));
  open("/checkout");

  await fillAddress();

  expect(await screen.findByText(words)).toBeDefined();
  expect(screen.getByLabelText<HTMLInputElement>("Street").value).toBe(
    address.street,
  );
});

test("checkout without a cart or a sign-in goes no further", async () => {
  await customer();
  open("/checkout");
  expect(await screen.findByText(/Your cart is empty\./)).toBeDefined();
  expect(screen.queryByLabelText("Street")).toBeNull();
});

test("a visitor signs in first and lands on the cart", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/login", () => signedInAnswer("token-1"));
  api.on("GET /api/me", () => accountAnswer());
  await startSession();
  const router = open("/checkout");

  await userEvent.type(
    await screen.findByLabelText("Email"),
    "casey@example.test",
  );
  await userEvent.type(screen.getByLabelText("Password"), "correct horse");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));

  await waitFor(() => {
    expect(router.state.location.pathname).toBe("/cart");
  });
});

test("a visitor who opens a payment signs in and comes back to it", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/login", () => signedInAnswer("token-1"));
  api.on(`GET ${path}`, () => payment());
  await startSession();
  const router = open(`/pay/${id}`);

  await userEvent.type(
    await screen.findByLabelText("Email"),
    "casey@example.test",
  );
  await userEvent.type(screen.getByLabelText("Password"), "correct horse");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));

  expect(await screen.findByLabelText("Card number")).toBeDefined();
  expect(router.state.location.pathname).toBe(`/pay/${id}`);
});

test("the test page shows the order and leads nowhere else", async () => {
  const api = await customer();
  api.on(`GET ${path}`, () => payment());
  open(`/pay/${id}`);

  expect(
    await screen.findByText("This is a test page. No money moves."),
  ).toBeDefined();
  expect(
    Array.from(document.querySelectorAll("dl > *")).map(
      (part) => part.textContent,
    ),
  ).toEqual([
    'Coaster "Happy 30" x2',
    "24.00 EUR",
    "Delivery",
    "5.00 EUR",
    "Total",
    "29.00 EUR",
  ]);
  expect(screen.queryAllByRole("link")).toHaveLength(0);
  expect(screen.getByRole("button", { name: "Pay 29.00 EUR" })).toBeDefined();
  expect(
    screen.getByLabelText("Card number").getAttribute("autocomplete"),
  ).toBe("off");
});

test("the test number pays and never leaves the browser", async () => {
  const api = await customer();
  api.on(
    "GET /api/cart",
    () => cartAnswer([line]),
    () => cartAnswer(),
  );
  api.on(`GET ${path}`, () => payment());
  api.on(`POST ${path}/pay`, () => Response.json({ status: "paid" }));
  const router = open("/cart");
  await screen.findByText("Happy 30");
  await act(() => router.navigate(`/pay/${id}`));

  await userEvent.type(
    await screen.findByLabelText("Card number"),
    "4242 4242 4242 4242{Enter}",
  );

  expect(
    await screen.findByRole("heading", { name: "Thanks for your order" }),
  ).toBeDefined();
  expect(router.state.location.pathname).toBe("/thanks");
  expect(api.to(`POST ${path}/pay`)).toHaveLength(1);

  for (const call of api.calls) {
    const sent = `${call.path} ${call.body} ${JSON.stringify([...call.headers])}`;
    expect(sent).not.toContain("4242");
  }

  expect([localStorage.length, sessionStorage.length]).toEqual([0, 0]);
  expect(
    within(screen.getByRole("banner")).getByRole("link", { name: "Cart" }),
  ).toBeDefined();
});

test.each(["", "4111 1111 1111 1111", "4242 4242 4242 424"])(
  "the number %j is refused in the browser",
  async (number) => {
    const api = await customer();
    api.on(`GET ${path}`, () => payment());
    open(`/pay/${id}`);
    const box = await screen.findByLabelText("Card number");

    await userEvent.type(box, `${number}{Enter}`);

    expect(await screen.findByText("Use the test number.")).toBeDefined();
    expect(api.to(`POST ${path}/pay`)).toHaveLength(0);
  },
);

test("Decline goes back to the cart with its line", async () => {
  const api = await customer();
  api.on("GET /api/cart", () => cartAnswer([line]));
  api.on(`GET ${path}`, () => payment());
  api.on(`POST ${path}/decline`, () => Response.json({ status: "failed" }));
  open(`/pay/${id}`);

  await userEvent.click(await screen.findByRole("button", { name: "Decline" }));

  expect(
    await screen.findByText(
      "The payment was declined. Your cart is still here.",
    ),
  ).toBeDefined();
  expect(screen.getByText("Happy 30")).toBeDefined();
});

test("both buttons rest while a payment is on its way", async () => {
  const api = await customer();
  const held = heldAnswer();
  api.on(`GET ${path}`, () => payment());
  api.on(`POST ${path}/decline`, held.answer);
  open(`/pay/${id}`);

  await userEvent.dblClick(
    await screen.findByRole("button", { name: "Decline" }),
  );

  for (const button of screen.getAllByRole<HTMLButtonElement>("button")) {
    expect(button.disabled).toBe(true);
  }

  await act(() => held.reply(Response.json({ status: "failed" })));
  await screen.findByRole("heading", { name: "Your cart" });
  expect(api.to(`POST ${path}/decline`)).toHaveLength(1);
});

test("a payment that ran out in the meantime says so", async () => {
  const api = await customer();
  api.on(
    `GET ${path}`,
    () => payment(),
    () => payment("expired"),
  );
  api.on(`POST ${path}/pay`, () => problemAnswer(409, "This payment is over."));
  open(`/pay/${id}`);

  await userEvent.type(
    await screen.findByLabelText("Card number"),
    "4242424242424242{Enter}",
  );

  const link = await screen.findByRole("link", { name: "Back to your cart" });
  expect(link.getAttribute("href")).toBe("/cart");
  expect(screen.queryByLabelText("Card number")).toBeNull();
});

test("a lost answer keeps the page and Pay can go again", async () => {
  const api = await customer();
  api.on(`GET ${path}`, () => payment());
  api.on(`POST ${path}/pay`, noNetwork, () =>
    Response.json({ status: "paid" }),
  );
  open(`/pay/${id}`);
  await userEvent.type(
    await screen.findByLabelText("Card number"),
    "4242424242424242{Enter}",
  );
  await screen.findByText("The shop can't be reached. Try again in a moment.");

  await userEvent.click(screen.getByRole("button", { name: "Pay 29.00 EUR" }));

  expect(
    await screen.findByRole("heading", { name: "Thanks for your order" }),
  ).toBeDefined();
});

test.each([
  ["paid", "Thanks for your order"],
  ["failed", "TraceXact test payment"],
  ["expired", "TraceXact test payment"],
])("a payment that is %s opens on its own text", async (status, heading) => {
  const api = await customer();
  api.on(`GET ${path}`, () => payment(status));
  open(`/pay/${id}`);

  expect(await screen.findByRole("heading", { name: heading })).toBeDefined();
  await waitFor(() => {
    expect(screen.queryByText(/This payment is over\./) === null).toBe(
      status === "paid",
    );
  });
});

test("an unknown payment shows the not-found text", async () => {
  const api = await customer();
  api.on("GET /api/payments/mock/nope", () =>
    problemAnswer(404, "There's nothing here."),
  );
  open("/pay/nope");

  expect(
    await screen.findByRole("heading", { name: "There's nothing here." }),
  ).toBeDefined();
});
