import { QueryClientProvider } from "@tanstack/react-query";
import { act, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createMemoryRouter, RouterProvider } from "react-router";
import { expect, test, vi } from "vitest";
import {
  cartFull,
  deliveryCents,
  moveGuestLines,
  noRoomTitle,
} from "../src/api/cart";
import { cleanText, textProblem } from "../src/api/engraving";
import { queryClient } from "../src/api/queryClient";
import { signedIn, signedOut, startSession } from "../src/api/session";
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
  type FakeLine,
} from "./fakeApi";
import { engravingCases, spec } from "./repoFiles";

const coaster = {
  id: "01a27b6f-ed01-7e3b-b15b-842ca7b32ff6",
  name: "Coaster",
  material: "wood",
  price_cents: 1200,
  description: "It's oak, 10 cm across. Your line goes across the middle.",
};
const plaque = {
  id: "01a27b6f-ed10-7399-ba7d-340329c2d7a1",
  name: "Plaque",
  material: "metal",
  price_cents: 3900,
  description: "It's brass, 20 by 15 cm.",
};
const unknownItem = "01a27b6f-ed01-7e3b-b15b-000000000000";
const stored = "tx_guest_cart";
const uuid =
  /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

function line(
  text: string,
  quantity = 1,
  item: { id: string; name: string; price_cents: number } = coaster,
): FakeLine {
  return {
    id: `line-${text}`,
    item: { id: item.id, name: item.name, price_cents: item.price_cents },
    text,
    quantity,
  };
}

function guest(text: string, quantity = 1, item = coaster) {
  return { item_id: item.id, text, quantity };
}

function store(...lines: object[]): void {
  localStorage.setItem(stored, JSON.stringify(lines));
}

function storedLines(): unknown {
  return JSON.parse(localStorage.getItem(stored) ?? "[]");
}

function shop() {
  const api = fakeApi();
  api.on("GET /api/catalog", () => Response.json({ items: [coaster, plaque] }));

  return api;
}

async function signedInShop() {
  const api = shop();
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await startSession();

  return api;
}

function open(path: string) {
  const router = createMemoryRouter(routes, { initialEntries: [path] });
  render(
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
    </QueryClientProvider>,
  );

  return router;
}

function cartLink() {
  return within(screen.getByRole("banner")).getByRole("link", {
    name: /^Cart/,
  });
}

function lineTexts() {
  return screen.getAllByRole("listitem").map((item) => {
    const [name, text] = Array.from(item.querySelectorAll("p"));

    return [
      name?.textContent,
      text?.textContent,
      within(item).getByRole<HTMLSelectElement>("combobox").value,
    ];
  });
}

async function addLine(text: string, quantity = "1") {
  const box = await screen.findByLabelText("Your text");
  await userEvent.clear(box);
  await userEvent.type(box, text);
  await userEvent.selectOptions(screen.getByLabelText("Quantity"), quantity);
  await userEvent.click(screen.getByRole("button", { name: "Add to cart" }));
}

test.each(engravingCases)("the browser reads $name like the API", (item) => {
  const clean = cleanText(item.sent);

  expect(textProblem(clean)).toBe(item.problem);

  if (item.stored !== null) {
    expect(clean).toBe(item.stored);
  }
});

test("the browser's delivery fee is the API's", () => {
  const [, fee] = /delivery_cents:[\s\S]*?enum:\s*-\s*0\s*-\s*(\d+)/.exec(
    spec,
  ) ?? [null, null];

  expect(String(deliveryCents)).toBe(fee);
});

test("a guest's line stays in the browser and the header counts pieces", async () => {
  const api = shop();
  await startSession();
  open(`/catalog/${coaster.id}`);

  await addLine("  Mum\u2019s   mug ", "3");

  expect(await screen.findByText(/Added to your cart\./)).toBeDefined();
  expect(
    screen.getByRole("link", { name: "See your cart" }).getAttribute("href"),
  ).toBe("/cart");
  expect(storedLines()).toEqual([guest("Mum's mug", 3)]);
  expect(cartLink().textContent).toBe("Cart (3)");

  await addLine("Mum's mug", "9");

  await waitFor(() => {
    expect(storedLines()).toEqual([guest("Mum's mug", 10)]);
  });
  expect(cartLink().textContent).toBe("Cart (10)");
  expect(api.calls.map((call) => call.path)).toEqual(["/api/catalog"]);
});

test("the preview shows the text as it's typed", async () => {
  shop();
  await startSession();
  open(`/catalog/${coaster.id}`);

  await userEvent.type(await screen.findByLabelText("Your text"), "Happy");

  expect(document.querySelector("main svg text")?.textContent).toBe("Happy");
  await userEvent.type(screen.getByLabelText("Your text"), " 30");
  expect(document.querySelector("main svg text")?.textContent).toBe("Happy 30");
});

test("a wrong character gets its line and adds nothing", async () => {
  shop();
  await startSession();
  open(`/catalog/${coaster.id}`);

  await addLine("I \u2665 you");

  const problem = await screen.findByText(
    "Use letters, numbers, spaces and . , ' - & ! ?",
  );
  const box = screen.getByLabelText("Your text");
  expect(box.getAttribute("aria-describedby")).toContain(problem.id);
  expect(box.getAttribute("aria-invalid")).toBe("true");
  expect(localStorage.length).toBe(0);
  expect(screen.queryByText(/can't be reached/)).toBeNull();

  await userEvent.type(box, "!");
  expect(screen.queryByText(/Use letters/)).toBeNull();
});

test("a guest's 21st line is refused", async () => {
  shop();
  store(...Array.from({ length: 20 }, (_, n) => guest(`Line ${String(n)}`)));
  await startSession();
  open(`/catalog/${coaster.id}`);

  await addLine("One more");

  expect(await screen.findByText("Your cart is full.")).toBeDefined();
  expect(storedLines()).toHaveLength(20);
});

test("a guest's cart shows today's prices, the fee and the total", async () => {
  shop();
  store(guest("Happy 30", 3), guest("Room 4", 1, plaque));
  await startSession();
  open("/cart");

  expect(await screen.findByText("36.00 EUR")).toBeDefined();
  expect(lineTexts()).toEqual([
    ["Coaster", "Happy 30", "3"],
    ["Plaque", "Room 4", "1"],
  ]);
  expect(screen.getByText("12.00 EUR each")).toBeDefined();
  expect(screen.queryByText("39.00 EUR each")).toBeNull();
  // 3 * 12.00 + 39.00 + 5.00 = 80.00.
  expect(
    Array.from(document.querySelectorAll("dl > *"), (part) => part.textContent),
  ).toEqual(["Delivery", "5.00 EUR", "Total", "80.00 EUR"]);
  expect(
    screen.getByText(/to check out\. Your cart comes with you\./).textContent,
  ).toBe("Sign in or register to check out. Your cart comes with you.");
  expect(document.title).toBe("Your cart · TraceXact");
});

test("a guest changes a quantity and removes a line", async () => {
  shop();
  store(guest("Happy 30", 3), guest("Room 4", 1, plaque));
  await startSession();
  open("/cart");
  const first = (await screen.findAllByRole("listitem"))[0] ?? document.body;

  await userEvent.selectOptions(within(first).getByLabelText("Quantity"), "5");
  await waitFor(() => {
    expect(storedLines()).toEqual([
      guest("Happy 30", 5),
      guest("Room 4", 1, plaque),
    ]);
  });
  await userEvent.click(within(first).getByRole("button", { name: "Remove" }));

  await waitFor(() => {
    expect(storedLines()).toEqual([guest("Room 4", 1, plaque)]);
  });
  await userEvent.click(screen.getByRole("button", { name: "Remove" }));
  expect(await screen.findByText(/Your cart is empty\./)).toBeDefined();
  expect(
    screen.getByRole("link", { name: "See the catalog" }).getAttribute("href"),
  ).toBe("/catalog");
  expect(localStorage.length).toBe(0);
  expect(cartLink().textContent).toBe("Cart");
});

test("another tab's change shows at once", async () => {
  shop();
  await startSession();
  open("/");
  expect(cartLink().textContent).toBe("Cart");

  store(guest("Happy 30", 2));
  act(() => {
    window.dispatchEvent(new StorageEvent("storage", { key: stored }));
  });

  expect(cartLink().textContent).toBe("Cart (2)");
});

test.each([
  ["broken JSON", "{"],
  ["an object", '{"a":1}'],
  ["a markup text", JSON.stringify([guest("<b>Lea</b>")])],
  ["a quantity of 11", JSON.stringify([guest("Happy", 11)])],
  ["a fraction", JSON.stringify([guest("Happy", 1.5)])],
  [
    "an item that isn't an id",
    JSON.stringify([{ ...guest("A"), item_id: "x" }]),
  ],
  ["a price", JSON.stringify([{ ...guest("Happy"), price_cents: 1 }])],
])("%s in the storage counts as nothing", async (_, raw) => {
  shop();
  localStorage.setItem(stored, raw);
  await startSession();
  open("/cart");

  expect(await screen.findByText(/Your cart is empty\./)).toBeDefined();
});

test("a browser that refuses the storage keeps the lines in the tab", async () => {
  shop();
  const refuse = vi
    .spyOn(Storage.prototype, "setItem")
    .mockImplementation(() => {
      throw new DOMException("QuotaExceededError");
    });
  await startSession();
  open(`/catalog/${coaster.id}`);

  await addLine("Happy 30", "2");

  await waitFor(() => {
    expect(cartLink().textContent).toBe("Cart (2)");
  });
  refuse.mockRestore();
  await userEvent.click(cartLink());
  await userEvent.click(await screen.findByRole("button", { name: "Remove" }));
  await waitFor(() => {
    expect(cartLink().textContent).toBe("Cart");
  });
});

test("an account's line goes to the API and its answer is the cart", async () => {
  const api = await signedInShop();
  api.on("POST /api/cart/lines", () => cartAnswer([line("Happy 30", 2)]));
  open(`/catalog/${coaster.id}`);

  await addLine("Happy 30", "2");

  await waitFor(() => {
    expect(cartLink().textContent).toBe("Cart (2)");
  });
  const [call] = api.to("POST /api/cart/lines");
  expect(JSON.parse(call?.body ?? "")).toEqual(guest("Happy 30", 2));
  expect(call?.headers.get("Authorization")).toBe("Bearer token-1");
  expect(localStorage.length).toBe(0);
});

test("a full account cart shows the API's line", async () => {
  const api = await signedInShop();
  api.on("POST /api/cart/lines", () =>
    problemAnswer(400, "Your cart is full."),
  );
  open(`/catalog/${coaster.id}`);

  await addLine("Happy 30");

  expect(await screen.findByText("Your cart is full.")).toBeDefined();
});

test("an account changes a quantity and removes a line through the API", async () => {
  const api = await signedInShop();
  api.on("GET /api/cart", () => cartAnswer([line("Happy", 3), line("Room")]));
  api.on("PATCH /api/cart/lines/line-Happy", () =>
    cartAnswer([line("Happy", 5), line("Room")]),
  );
  api.on("DELETE /api/cart/lines/line-Room", () =>
    cartAnswer([line("Happy", 5)]),
  );
  open("/cart");
  const [first, second] = await screen.findAllByRole("listitem");

  await userEvent.selectOptions(
    within(first ?? document.body).getByLabelText("Quantity"),
    "5",
  );
  expect(await screen.findByText("60.00 EUR")).toBeDefined();
  expect(api.to("PATCH /api/cart/lines/line-Happy")[0]?.body).toBe(
    '{"quantity":5}',
  );
  await userEvent.click(
    within(second ?? document.body).getByRole("button", { name: "Remove" }),
  );

  await waitFor(() => {
    expect(lineTexts()).toEqual([["Coaster", "Happy", "5"]]);
  });
  expect(screen.queryByText(/to check out/)).toBeNull();
});

test("Remove takes no second click while its request is out", async () => {
  const api = await signedInShop();
  const held = heldAnswer();
  api.on("GET /api/cart", () => cartAnswer([line("Happy", 3)]));
  api.on("DELETE /api/cart/lines/line-Happy", held.answer);
  open("/cart");
  const button = await screen.findByRole("button", { name: "Remove" });

  await userEvent.dblClick(button);
  expect((button as HTMLButtonElement).disabled).toBe(true);
  await held.reply(cartAnswer([]));

  expect(await screen.findByText(/Your cart is empty\./)).toBeDefined();
  expect(api.to("DELETE /api/cart/lines/line-Happy")).toHaveLength(1);
});

test("a wrong quantity gets the API's line under its list", async () => {
  const api = await signedInShop();
  api.on("POST /api/cart/lines", () =>
    problemAnswer(400, "Some fields need a second look.", [
      {
        field: "quantity",
        code: "invalid",
        detail: "Use a whole number from 1 to 10.",
      },
    ]),
  );
  open("/catalog/01a27b6f-ed01-7e3b-b15b-842ca7b32ff6");
  const box = await screen.findByLabelText("Your text");
  await userEvent.type(box, "Happy 30");
  await userEvent.click(screen.getByRole("button", { name: "Add to cart" }));

  const problem = await screen.findByText("Use a whole number from 1 to 10.");
  expect(
    screen.getByLabelText("Quantity").getAttribute("aria-describedby"),
  ).toBe(problem.id);
  expect(box.getAttribute("aria-invalid")).toBeNull();
});

test("the cart page reads the cart again each time it opens", async () => {
  const api = await signedInShop();
  api.on(
    "GET /api/cart",
    () => cartAnswer([line("Happy")]),
    () => cartAnswer([line("Happy", 1, { ...coaster, price_cents: 1300 })]),
  );
  const router = open("/");
  await waitFor(() => {
    expect(cartLink().textContent).toBe("Cart (1)");
  });

  await act(() => router.navigate("/cart"));

  // 13.00 + 5.00 = 18.00.
  expect(await screen.findByText("18.00 EUR")).toBeDefined();
});

test("an account's cart that can't be read shows the shop's line", async () => {
  const api = await signedInShop();
  api.on("GET /api/cart", () => problemAnswer(429, "Too many tries."));
  open("/cart");

  expect(await screen.findByText("Too many tries.")).toBeDefined();
});

test("a guest who signs in from the cart comes back to it with the lines", async () => {
  const api = shop();
  store(guest("Happy 30", 3));
  api.on("POST /api/auth/login", () => signedInAnswer("token-1"));
  api.on("POST /api/cart/merge", () => cartAnswer([line("Happy 30", 5)]));
  await startSession();
  const router = open("/cart");

  await userEvent.click(
    await within(screen.getByRole("main")).findByRole("link", {
      name: "Sign in",
    }),
  );
  await userEvent.type(screen.getByLabelText("Email"), "casey@example.test");
  await userEvent.type(screen.getByLabelText("Password"), "a long password");
  api.on("GET /api/cart", () => cartAnswer([line("Happy 30", 5)]));
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));

  await waitFor(() => {
    expect(lineTexts()).toEqual([["Coaster", "Happy 30", "5"]]);
  });
  expect(router.state.location.pathname).toBe("/cart");
  expect(api.to("POST /api/cart/merge")).toHaveLength(1);
  expect(JSON.parse(api.to("POST /api/cart/merge")[0]?.body ?? "")).toEqual({
    key: expect.stringMatching(uuid) as string,
    lines: [guest("Happy 30", 3)],
  });
  expect(localStorage.length).toBe(0);
});

test("the way from the cart survives the step from sign-in to register", async () => {
  const api = shop();
  store(guest("Happy 30"));
  api.on("POST /api/auth/register", () => signedInAnswer("token-1"));
  api.on("POST /api/cart/merge", () => cartAnswer([line("Happy 30")]));
  await startSession();
  const router = open("/cart");

  await userEvent.click(
    await within(screen.getByRole("main")).findByRole("link", {
      name: "Sign in",
    }),
  );
  await userEvent.click(screen.getByRole("link", { name: "Make an account" }));
  await userEvent.type(screen.getByLabelText("Name"), "Casey Demo");
  await userEvent.click(screen.getByRole("button", { name: "Register" }));

  await waitFor(() => {
    expect(router.state.location.pathname).toBe("/cart");
  });
});

test("a guest's lines move after a reload that signs in", async () => {
  store(guest("Happy 30"));
  const api = await signedInShop();
  api.on("POST /api/cart/merge", () => cartAnswer([line("Happy 30")]));
  open("/");

  await waitFor(() => {
    expect(localStorage.length).toBe(0);
  });
  expect(cartLink().textContent).toBe("Cart (1)");
});

test("lines that don't fit wait and move after a removal", async () => {
  store(guest("Guest"));
  const full = [line("One"), line("Two")];
  const api = await signedInShop();
  api.on("GET /api/cart", () => cartAnswer(full));
  // The first try runs before the cart is known. The second runs once it is.
  let room = false;
  api.on("POST /api/cart/merge", () =>
    room
      ? cartAnswer([line("Two"), line("Guest")])
      : problemAnswer(400, "Those lines don't fit in your cart."),
  );
  api.on("DELETE /api/cart/lines/line-One", () => {
    room = true;

    return cartAnswer([line("Two")]);
  });
  open("/cart");

  expect(
    await screen.findByText(
      "The lines you picked before you signed in don't fit in your cart yet. Remove some lines to make room.",
    ),
  ).toBeDefined();
  expect(storedLines()).toEqual([guest("Guest")]);
  await userEvent.click(
    screen.getAllByRole("button", { name: "Remove" })[0] ?? document.body,
  );

  await waitFor(() => {
    expect(lineTexts()).toEqual([
      ["Coaster", "Two", "1"],
      ["Coaster", "Guest", "1"],
    ]);
  });
  expect(screen.queryByText(/don't fit/)).toBeNull();
  expect(localStorage.length).toBe(0);
});

test("a line with an unknown item goes before a guest sees the cart", async () => {
  shop();
  store(guest("Happy 30"), { ...guest("Ghost"), item_id: unknownItem });
  await startSession();
  open("/cart");

  await waitFor(() => {
    expect(storedLines()).toEqual([guest("Happy 30")]);
  });
  expect(cartLink().textContent).toBe("Cart (1)");
  expect(lineTexts()).toEqual([["Coaster", "Happy 30", "1"]]);
});

test("a line the API refuses goes and the others move", async () => {
  store({ ...guest("Ghost"), item_id: unknownItem }, guest("Happy 30"));
  const api = await signedInShop();
  api.on(
    "POST /api/cart/merge",
    () =>
      problemAnswer(400, "Some fields need a second look.", [
        {
          field: "lines.0.item_id",
          code: "invalid",
          detail: "Pick an item from the catalog.",
        },
      ]),
    () => cartAnswer([line("Happy 30")]),
  );
  open("/");

  await waitFor(() => {
    expect(localStorage.length).toBe(0);
  });
  const calls = api.to("POST /api/cart/merge");
  expect(calls).toHaveLength(2);
  expect(calls[1]?.body).toContain("Happy 30");
  expect(calls[1]?.body).not.toContain("Ghost");
  expect(cartLink().textContent).toBe("Cart (1)");
});

test("each Remove button is described by its line", async () => {
  shop();
  store(guest("Room 4 & 5"));
  await startSession();
  open("/cart");

  const button = await screen.findByRole("button", { name: "Remove" });
  // The attribute is a list of ids. A space ends an id.
  const ids = (button.getAttribute("aria-describedby") ?? "").split(" ");
  expect(ids.map((id) => document.getElementById(id)?.textContent)).toEqual([
    "CoasterRoom 4 & 5",
  ]);
});

test("a move without an answer keeps the lines and says nothing", async () => {
  store(guest("Happy 30"));
  const api = await signedInShop();
  api.on("POST /api/cart/merge", noNetwork);
  open("/cart");

  await waitFor(() => {
    expect(api.to("POST /api/cart/merge").length).toBeGreaterThan(0);
  });
  expect(await screen.findByText(/Your cart is empty\./)).toBeDefined();
  expect(storedLines()).toEqual([guest("Happy 30")]);
  expect(screen.queryByText(/don't fit/)).toBeNull();
});

test("a move whose answer got lost goes again with its key and lines", async () => {
  store(guest("Happy 30", 2));
  const api = await signedInShop();
  const merges = () =>
    api
      .to("POST /api/cart/merge")
      .map(({ body }) => JSON.parse(body) as { key: string; lines: unknown[] });
  api.on("POST /api/cart/merge", noNetwork);
  await act(() => moveGuestLines());
  const [lost] = merges();
  // The guest adds to the cart before the next try.
  store(guest("Happy 30", 3), guest("Room 4", 1, plaque));
  api.on("POST /api/cart/merge", () => cartAnswer([line("Happy 30", 2)]));

  await moveGuestLines();
  await moveGuestLines();

  expect(merges()).toHaveLength(4);
  expect(merges().slice(0, 3)).toEqual([lost, lost, lost]);
  expect(merges()[3]?.key).toMatch(uuid);
  expect(merges()[3]?.key).not.toBe(lost?.key);
  expect(merges()[3]?.lines).toEqual([
    guest("Happy 30", 1),
    guest("Room 4", 1, plaque),
  ]);
  expect(localStorage.length).toBe(0);
});

test("a line newer than the kept move follows it on its own", async () => {
  const sentBefore = "0c6b8f2e-3d14-4a57-9e08-5b7f1a2c9d63";
  const kept = {
    key: sentBefore,
    lines: [guest("Happy 30", 2)],
  };
  store(guest("Happy 30", 2), guest("Room 4", 1, plaque));
  localStorage.setItem("tx_guest_move", JSON.stringify(kept));
  const api = await signedInShop();
  api.on(
    "POST /api/cart/merge",
    () => cartAnswer([line("Happy 30", 2)]),
    () => cartAnswer([line("Happy 30", 2), line("Room 4", 1, plaque)]),
  );
  open("/cart");

  await waitFor(() => {
    expect(localStorage.length).toBe(0);
  });
  const bodies = api
    .to("POST /api/cart/merge")
    .map(({ body }) => JSON.parse(body) as { key: string; lines: unknown[] });
  expect(bodies).toHaveLength(2);
  expect(bodies[0]).toEqual(kept);
  expect(bodies[1]?.key).not.toBe(kept.key);
  expect(bodies[1]?.lines).toEqual([guest("Room 4", 1, plaque)]);
});

test("the app knows the titles the spec shows", () => {
  expect(spec).toContain(`title: '${cartFull}'`);
  expect(spec).toContain(`title: "${noRoomTitle}"`);
});

test("30 letters typed in two parts fill the box", async () => {
  shop();
  await startSession();
  open(`/catalog/${coaster.id}`);
  const box = await screen.findByLabelText<HTMLInputElement>("Your text");

  await userEvent.click(box);
  await userEvent.paste("c\u030C".repeat(31));

  expect(box.value).toBe("\u010D".repeat(30));
});

test("a server error keeps the key and a refusal drops it", async () => {
  store(guest("Happy 30"));
  const api = await signedInShop();
  const keys = () =>
    api
      .to("POST /api/cart/merge")
      .map(({ body }) => (JSON.parse(body) as { key: string }).key);
  api.on(
    "POST /api/cart/merge",
    () => problemAnswer(500, "Something went wrong on our side."),
    () => problemAnswer(400, "Those lines don't fit in your cart."),
    () => cartAnswer([line("Happy 30")]),
  );

  await moveGuestLines();
  await moveGuestLines();
  await moveGuestLines();

  const [first, second, third] = keys();
  expect(second).toBe(first);
  expect(third).not.toBe(first);
  expect(localStorage.length).toBe(0);
});

test("Enter in the text box adds the line", async () => {
  shop();
  await startSession();
  open(`/catalog/${coaster.id}`);

  await userEvent.type(
    await screen.findByLabelText("Your text"),
    "Happy 30{Enter}",
  );

  expect(await screen.findByText(/Added to your cart\./)).toBeDefined();
  expect(storedLines()).toEqual([guest("Happy 30")]);
});

test("a late answer for one account never shows to the next", async () => {
  const api = await signedInShop();
  const late = heldAnswer();
  api.on("POST /api/cart/lines", late.answer);
  open(`/catalog/${coaster.id}`);
  await addLine("Robin's line");

  act(() => {
    signedOut();
    signedIn("token-2");
  });
  await act(() => late.reply(cartAnswer([line("Robin's line", 7)])));

  await waitFor(() => {
    expect(api.to("GET /api/cart").length).toBeGreaterThan(1);
  });
  expect(cartLink().textContent).toBe("Cart");
});

test("sign-out drops the account's cart from the page", async () => {
  const api = await signedInShop();
  api.on("GET /api/me", () => accountAnswer());
  api.on("GET /api/cart", () => cartAnswer([line("Happy", 4)]));
  api.on("POST /api/auth/logout", () => {
    document.cookie = "tx_csrf=; path=/; max-age=0";

    return new Response(null, { status: 204 });
  });
  open("/account");
  await waitFor(() => {
    expect(cartLink().textContent).toBe("Cart (4)");
  });

  await userEvent.click(screen.getByRole("button", { name: "Sign out" }));

  await waitFor(() => {
    expect(cartLink().textContent).toBe("Cart");
  });
  expect(queryClient.getQueryData(["account", "cart"])).toBeUndefined();
});
