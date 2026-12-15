import { QueryClientProvider } from "@tanstack/react-query";
import { act, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createMemoryRouter, RouterProvider } from "react-router";
import { expect, test, vi } from "vitest";
import { queryClient } from "../src/api/queryClient";
import { signedOut, startSession } from "../src/api/session";
import { firstCharacters, formatPrice } from "../src/format";
import { routes } from "../src/routes";
import { csrf, fakeApi, heldAnswer, noNetwork, problemAnswer } from "./fakeApi";

// The answers follow CatalogList, PortfolioList, StaffList and About in docs/openapi.yaml.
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
  description: "It's brass, 20 by 15 cm.\nA hook on the back holds it.",
};
const award = {
  id: "01a27b6f-ed0b-784e-8e15-cfac8e70aa96",
  name: "Award",
  material: "glass",
  price_cents: 4500,
  description: "It's a block of thick glass on a black base, 15 cm tall.",
};

function catalogAnswer(items: object[] = [coaster, plaque, award]): Response {
  return Response.json({ items });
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

test.each([
  [1, "0.01 EUR"],
  [900, "9.00 EUR"],
  [1205, "12.05 EUR"],
  [1350, "13.50 EUR"],
  [100000, "1,000.00 EUR"],
])("%i cents reads %s", (cents, words) => {
  expect(formatPrice(cents)).toBe(words);
});

test("an emoji counts as one character", () => {
  expect(firstCharacters("ab\u{1F600}cd", 3)).toBe("ab\u{1F600}");
});

test("the catalog shows a card for each item in the API's order", async () => {
  const api = fakeApi();
  api.on("GET /api/catalog", () => catalogAnswer());
  await startSession();
  open("/catalog");

  const cards = await screen.findAllByRole("listitem");

  expect(cards.map((card) => card.textContent)).toEqual([
    "CoasterWood, 12.00 EUR",
    "PlaqueMetal, 39.00 EUR",
    "AwardGlass, 45.00 EUR",
  ]);
  expect(
    within(cards[0] ?? document.body)
      .getByRole("link")
      .getAttribute("href"),
  ).toBe("/catalog/01a27b6f-ed01-7e3b-b15b-842ca7b32ff6");
  expect(document.title).toBe("Catalog · TraceXact");
});

test("the list and then an item make one catalog request", async () => {
  const api = fakeApi();
  api.on("GET /api/catalog", () => catalogAnswer());
  await startSession();
  open("/catalog");

  await userEvent.click(await screen.findByRole("link", { name: /Plaque/ }));

  expect(
    await screen.findByRole("heading", { level: 1, name: "Plaque" }),
  ).toBeDefined();
  expect(api.to("GET /api/catalog")).toHaveLength(1);
});

test("an item address on its own reads the list and shows the item", async () => {
  const api = fakeApi();
  api.on("GET /api/catalog", () => catalogAnswer());
  await startSession();
  open("/catalog/01a27b6f-ed10-7399-ba7d-340329c2d7a1");

  expect(
    await screen.findByRole("heading", { level: 1, name: "Plaque" }),
  ).toBeDefined();
  expect(screen.getByText("Metal, 39.00 EUR")).toBeDefined();
  expect(document.title).toBe("Plaque · TraceXact");
  // A line break the admin typed stays in the text. The page shows it as a new line.
  const description = screen.getByText(/It's brass/);
  expect(description.textContent).toBe(
    "It's brass, 20 by 15 cm.\nA hook on the back holds it.",
  );
  expect(description.className).toMatch(/text/);
  // Catalog stays current on an item page.
  expect(
    screen.getByRole("link", { name: "Catalog" }).getAttribute("aria-current"),
  ).toBe("page");
});

test.each([
  ["an unknown id", "01a27b6f-ed01-7e3b-b15b-000000000000"],
  ["a malformed id", "coaster"],
  ["an upper-case id", "01A27B6F-ED01-7E3B-B15B-842CA7B32FF6"],
])("%s shows the not-found text", async (_, id) => {
  const api = fakeApi();
  api.on("GET /api/catalog", () => catalogAnswer());
  await startSession();
  open(`/catalog/${id}`);

  expect(
    await screen.findByRole("heading", {
      level: 1,
      name: "There's nothing here.",
    }),
  ).toBeDefined();
  expect(
    screen
      .getByRole("link", { name: "Back to the catalog" })
      .getAttribute("href"),
  ).toBe("/catalog");
  expect(document.title).toBe("TraceXact");
});

test("the text box stops at 30 characters and an emoji counts as one", async () => {
  const api = fakeApi();
  api.on("GET /api/catalog", () => catalogAnswer());
  await startSession();
  const router = open("/catalog/01a27b6f-ed01-7e3b-b15b-842ca7b32ff6");
  const box = await screen.findByLabelText("Your text");

  await userEvent.type(box, "\u{1F600}" + "a".repeat(30) + "{Enter}");

  expect((box as HTMLInputElement).value).toBe("\u{1F600}" + "a".repeat(29));
  expect(box.getAttribute("aria-describedby")).toBe("your-text-hint");
  expect(router.state.location.pathname).toBe(
    "/catalog/01a27b6f-ed01-7e3b-b15b-842ca7b32ff6",
  );
  expect(router.state.location.search).toBe("");
  expect(localStorage.length).toBe(0);
  expect(sessionStorage.length).toBe(0);
  expect(api.calls).toHaveLength(1);
});

test("every value from the API shows as text", async () => {
  const markup = "<img src=x onerror=alert(1)>";
  const api = fakeApi();
  api.on("GET /api/catalog", () =>
    catalogAnswer([{ ...coaster, name: markup, description: markup }]),
  );
  api.on("GET /api/portfolio", () =>
    Response.json({
      items: [
        {
          id: "01a27b6f-ffff-7000-8000-000000000001",
          title: markup,
          description: markup,
          position: 1,
        },
      ],
    }),
  );
  api.on("GET /api/team", () =>
    Response.json({
      items: [
        {
          id: "01a27b6f-ffff-7000-8000-000000000002",
          name: markup,
          job: markup,
          about: markup,
          position: 1,
        },
      ],
    }),
  );
  api.on("GET /api/about", () => Response.json({ text: markup }));
  await startSession();

  for (const [path, count] of [
    ["/catalog", 1],
    [`/catalog/${coaster.id}`, 2],
    ["/portfolio", 2],
    ["/team", 3],
    ["/about", 1],
  ] as const) {
    open(path);

    expect(await screen.findAllByText(markup)).toHaveLength(count);
    expect(document.querySelector("main img")).toBeNull();
    document.body.innerHTML = "";
  }
});

test("the portfolio and the team keep the API's order", async () => {
  const api = fakeApi();
  api.on("GET /api/portfolio", () =>
    Response.json({
      items: [
        {
          id: "01a27b6f-ffff-7000-8000-000000000003",
          title: "Walnut sign",
          description: "",
          position: 1,
        },
        {
          id: "01a27b6f-ffff-7000-8000-000000000004",
          title: "Oak sign",
          description: "Cut deep.",
          position: 2,
        },
      ],
    }),
  );
  api.on("GET /api/team", () =>
    Response.json({
      items: [
        {
          id: "01a27b6f-ed14-7f71-8705-2d4698af3b95",
          name: "Mara Kovač",
          job: "Owner",
          about: "Mara started the shop.",
          position: 1,
        },
        {
          id: "01a27b6f-ed16-7d5a-a2e2-aa8dbbca1ad4",
          name: "Dino Hadžić",
          job: "Designer",
          about: "Dino draws.",
          position: 2,
        },
      ],
    }),
  );
  await startSession();

  open("/portfolio");
  expect(
    (await screen.findAllByRole("listitem")).map((piece) => piece.textContent),
  ).toEqual(["Walnut sign", "Oak signCut deep."]);
  document.body.innerHTML = "";

  open("/team");
  expect(
    (await screen.findAllByRole("listitem")).map(
      (member) => member.textContent,
    ),
  ).toEqual([
    "Mara KovačOwnerMara started the shop.",
    "Dino HadžićDesignerDino draws.",
  ]);
  expect(document.title).toBe("Team · TraceXact");
});

test.each([
  ["/portfolio", "GET /api/portfolio", "There are no pieces yet."],
  ["/team", "GET /api/team", "There's no one on the team yet."],
])("%s shows its empty line", async (path, route, line) => {
  const api = fakeApi();
  api.on(route, () => Response.json({ items: [] }));
  await startSession();
  open(path);

  expect(await screen.findByText(line)).toBeDefined();
});

test("team and about say what the approved words say", async () => {
  const api = fakeApi();
  api.on("GET /api/team", () => Response.json({ items: [] }));
  api.on("GET /api/about", () =>
    Response.json({ text: "TraceXact engraves.\n\nThe shop is made up." }),
  );
  await startSession();

  open("/team");
  expect(
    await screen.findByText(
      "These are the people at the bench. They're made up too.",
    ),
  ).toBeDefined();
  document.body.innerHTML = "";

  open("/about");
  const text = await screen.findByText(/TraceXact engraves/);
  expect(text.textContent).toBe("TraceXact engraves.\n\nThe shop is made up.");
  expect(document.title).toBe("About · TraceXact");
});

test("the shop's pages need no session and send no token", async () => {
  const api = fakeApi();
  const refreshed = heldAnswer();
  api.on("POST /api/auth/refresh", refreshed.answer);
  api.on("GET /api/catalog", () => catalogAnswer());
  document.cookie = `tx_csrf=${csrf}; path=/`;
  const started = startSession();
  open("/catalog");

  expect(await screen.findByText("Coaster")).toBeDefined();
  expect(
    api.to("GET /api/catalog")[0]?.headers.get("Authorization"),
  ).toBeNull();

  await refreshed.reply(problemAnswer(429, "Too many tries."));
  await started;
});

test("a 429 shows the API's line at once", async () => {
  const api = fakeApi();
  api.on("GET /api/about", () => problemAnswer(429, "Too many tries."));
  await startSession();
  open("/about");

  expect(await screen.findByText("Too many tries.")).toBeDefined();
  expect(api.to("GET /api/about")).toHaveLength(1);
});

test("no answer shows the unreachable line after two retries", async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true });

  try {
    const api = fakeApi();
    api.on("GET /api/team", noNetwork);
    await startSession();
    open("/team");

    expect(await screen.findByText("Loading")).toBeDefined();
    await act(async () => {
      await vi.advanceTimersByTimeAsync(3500);
    });

    expect(
      await screen.findByText(
        "The shop can't be reached. Try again in a moment.",
      ),
    ).toBeDefined();
    expect(api.to("GET /api/team")).toHaveLength(3);
  } finally {
    vi.useRealTimers();
  }
});

test("a sign-out in another tab leaves the shop's content cached", async () => {
  const api = fakeApi();
  api.on("GET /api/catalog", () => catalogAnswer());
  await startSession();
  open("/catalog");
  await screen.findByText("Coaster");

  signedOut();

  await waitFor(() => {
    expect(queryClient.getQueryData(["shop", "catalog"])).toHaveLength(3);
  });
  expect(screen.getByText("Coaster")).toBeDefined();
});
