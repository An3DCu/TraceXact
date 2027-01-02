import { QueryClientProvider } from "@tanstack/react-query";
import { act, render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createMemoryRouter, RouterProvider } from "react-router";
import { expect, test } from "vitest";
import { queryClient } from "../src/api/queryClient";
import { startSession } from "../src/api/session";
import { routes } from "../src/routes";
import {
  accountAnswer,
  csrf,
  fakeApi,
  heldAnswer,
  noNetwork,
  problemAnswer,
  signedInAnswer,
} from "./fakeApi";

function person(id: string, name: string) {
  return { id, name, email: `${id}@example.test`, role: "staff" };
}

const ana = person("ana", "Ana Demo");
const sam = person("sam", "Sam Demo");

async function open(role: "staff" | "admin", where = "/staff/people") {
  const api = fakeApi();
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
  api.on("GET /api/me", () => accountAnswer("Ada Demo", role));
  await show(where);

  return api;
}

async function show(where: string) {
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await startSession();
  const router = createMemoryRouter(routes, { initialEntries: [where] });
  render(
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
    </QueryClientProvider>,
  );
}

function people(...items: object[]) {
  return () => Response.json({ items });
}

test("the admin finds the staff behind the second bar", async () => {
  const api = await open("admin", "/about");
  api.on("GET /api/admin/staff", people(ana, sam));
  const bar = await screen.findByRole("navigation", { name: "Staff" });

  await userEvent.click(within(bar).getByRole("link", { name: "People" }));

  const list = await screen.findAllByRole("listitem");
  expect(list.map((item) => item.textContent)).toEqual([
    "Ana Demoana@example.testRemove",
    "Sam Demosam@example.testRemove",
  ]);
  expect(document.title).toBe("People · TraceXact");
});

test("a staff member finds no link and no page", async () => {
  const api = await open("staff");

  expect(await screen.findByText("There's nothing here.")).toBeDefined();
  expect(document.title).toBe("TraceXact");
  const bar = screen.getByRole("navigation", { name: "Staff" });
  expect(within(bar).queryByRole("link", { name: "People" })).toBeNull();
  expect(api.to("GET /api/admin/staff")).toHaveLength(0);
});

test("a removal asks once and the list loses the person", async () => {
  const api = await open("admin", "/about");
  api.on("GET /api/admin/staff", people(ana, sam), people(ana));
  api.on(
    "DELETE /api/admin/staff/sam",
    () => new Response(null, { status: 204 }),
  );
  await userEvent.click(await screen.findByRole("link", { name: "People" }));

  const remove = await screen.findByRole("button", {
    name: "Remove",
    description: /Sam Demo/,
  });
  await userEvent.click(remove);
  const question = screen.getByRole("group", {
    name: "Remove Sam Demo from the staff? They become a customer.",
  });
  expect(api.to("DELETE /api/admin/staff/sam")).toHaveLength(0);
  await userEvent.click(within(question).getByRole("button", { name: "Yes" }));

  await waitFor(() => {
    expect(screen.getAllByRole("listitem")).toHaveLength(1);
  });
  expect(screen.getByRole("status").textContent).toBe(
    "Sam Demo is a customer now.",
  );
});

test("a late removal says so and the list loses the person", async () => {
  const api = await open("admin", "/about");
  api.on("GET /api/admin/staff", people(sam), people());
  api.on("DELETE /api/admin/staff/sam", () =>
    problemAnswer(404, "There's nothing here."),
  );
  await userEvent.click(await screen.findByRole("link", { name: "People" }));
  await userEvent.click(await screen.findByRole("button", { name: "Remove" }));
  await userEvent.click(screen.getByRole("button", { name: "Yes" }));

  expect(await screen.findByText("There's no one on the staff.")).toBeDefined();
  expect(screen.getByRole("status").textContent).toBe(
    "Sam Demo isn't on the staff any longer.",
  );
  expect(screen.queryByText("There's nothing here.")).toBeNull();
});

test("a removal that fails another way shows the API's line", async () => {
  const api = await open("admin", "/about");
  api.on("GET /api/admin/staff", people(sam));
  api.on("DELETE /api/admin/staff/sam", () =>
    problemAnswer(429, "Too many tries."),
  );
  await userEvent.click(await screen.findByRole("link", { name: "People" }));
  await userEvent.click(await screen.findByRole("button", { name: "Remove" }));
  await userEvent.click(screen.getByRole("button", { name: "Yes" }));

  expect(await screen.findByText("Too many tries.")).toBeDefined();
  expect(screen.getByRole("listitem").textContent).toContain("Sam Demo");
  expect(screen.getByRole("status").textContent).toBe("");

  api.on("POST /api/admin/staff", () => Response.json(ana, { status: 201 }));
  await userEvent.click(
    screen.getByRole("button", { name: "Make the account" }),
  );
  expect(
    await screen.findByText("Ana Demo is on the staff now."),
  ).toBeDefined();
  expect(screen.queryByText("Too many tries.")).toBeNull();
});

test("an empty list that can't be read again says why", async () => {
  const api = await open("admin", "/about");
  api.on("GET /api/admin/staff", people(), () =>
    problemAnswer(429, "Too many tries."),
  );
  await userEvent.click(await screen.findByRole("link", { name: "People" }));
  await screen.findByText("There's no one on the staff.");

  await userEvent.click(screen.getByRole("link", { name: "About" }));
  await screen.findByRole("heading", { name: "About" });
  await userEvent.click(screen.getByRole("link", { name: "People" }));

  expect(await screen.findByText("Too many tries.")).toBeDefined();
  expect(screen.queryByText("There's no one on the staff.")).toBeNull();
});

test("a refused change says so before the list is read again", async () => {
  const api = await open("admin", "/about");
  api.on("GET /api/admin/staff", people(sam), heldAnswer().answer);
  api.on("POST /api/admin/staff", () =>
    problemAnswer(400, "Some fields need a second look.", [
      { field: "name", code: "missing", detail: "Write a name." },
      { field: "password", code: "missing", detail: "Write a password." },
    ]),
  );
  await userEvent.click(await screen.findByRole("link", { name: "People" }));
  await screen.findByText("Sam Demo");

  await userEvent.click(
    screen.getByRole("button", { name: "Make the account" }),
  );

  expect(await screen.findByText("Write a name.")).toBeDefined();
  expect(screen.getByText("Write a password.")).toBeDefined();
});

test("a list read before the change never hides the new person", async () => {
  const api = await open("admin", "/about");
  const early = heldAnswer();
  api.on("GET /api/admin/staff", early.answer, people(sam));
  api.on("POST /api/admin/staff", () => Response.json(sam, { status: 201 }));
  await userEvent.click(await screen.findByRole("link", { name: "People" }));

  await userEvent.click(
    await screen.findByRole("button", { name: "Make the account" }),
  );
  await act(() => early.reply(Response.json({ items: [] })));

  expect(await screen.findByText("Sam Demo")).toBeDefined();
});

test("a press takes every older line away", async () => {
  const api = await open("admin", "/about");
  api.on(
    "GET /api/admin/staff",
    people(ana, sam),
    people(ana, sam),
    people(sam),
  );
  api.on("POST /api/admin/staff/former", () =>
    problemAnswer(400, "Some fields need a second look.", [
      {
        field: "email",
        code: "invalid",
        detail: "That person is on the staff already.",
      },
    ]),
  );
  api.on(
    "DELETE /api/admin/staff/ana",
    () => new Response(null, { status: 204 }),
  );
  const held = heldAnswer();
  api.on("DELETE /api/admin/staff/sam", held.answer);
  await userEvent.click(await screen.findByRole("link", { name: "People" }));
  await screen.findByText("Ana Demo");
  await userEvent.click(
    screen.getByRole("button", { name: "Bring them back" }),
  );
  await screen.findByText("That person is on the staff already.");

  // Both questions are open at once.
  for (const button of screen.getAllByRole("button", { name: "Remove" })) {
    await userEvent.click(button);
  }
  expect(screen.queryByText("That person is on the staff already.")).toBeNull();
  expect(screen.queryByText("Some fields need a second look.")).toBeNull();

  const [yes] = screen.getAllByRole("button", { name: "Yes" });
  if (yes === undefined) {
    throw new Error("No question is open.");
  }
  await userEvent.click(yes);
  await screen.findByText("Ana Demo is a customer now.");
  await userEvent.click(screen.getByRole("button", { name: "Yes" }));

  expect(screen.getByRole("status").textContent).toBe("");
});

test("an account whose answer got lost still shows in the list", async () => {
  const api = await open("admin", "/about");
  api.on("GET /api/admin/staff", people(), people(sam));
  api.on("POST /api/admin/staff", noNetwork);
  await userEvent.click(await screen.findByRole("link", { name: "People" }));
  await screen.findByText("There's no one on the staff.");

  await userEvent.click(
    screen.getByRole("button", { name: "Make the account" }),
  );

  expect(await screen.findByText("Sam Demo")).toBeDefined();
});

test("a new account goes out with its first password and empties the form", async () => {
  const api = await open("admin", "/about");
  api.on("GET /api/admin/staff", people(), people(sam));
  api.on(
    "POST /api/admin/staff",
    () => problemAnswer(409, "That email can't be used."),
    () => Response.json(sam, { status: 201 }),
  );
  await userEvent.click(await screen.findByRole("link", { name: "People" }));
  const form = await screen.findByRole("form", {
    name: "Make a staff account",
  });
  const password = within(form).getByLabelText("First password");
  await userEvent.type(within(form).getByLabelText("Name"), "Sam Demo");
  await userEvent.type(
    within(form).getByLabelText("Email"),
    "sam@example.test",
  );
  await userEvent.type(password, "blue-lamp-42");
  expect(password.getAttribute("type")).toBe("text");
  expect(password.getAttribute("spellcheck")).toBe("false");
  expect(password.getAttribute("autocapitalize")).toBe("none");
  expect(password.getAttribute("autocorrect")).toBe("off");
  const send = within(form).getByRole("button", { name: "Make the account" });

  await userEvent.click(send);
  expect(
    await within(form).findByText("That email can't be used."),
  ).toBeDefined();
  expect((password as HTMLInputElement).value).toBe("blue-lamp-42");

  await userEvent.click(send);
  expect(await screen.findByText("Sam Demo")).toBeDefined();
  expect(within(form).queryByDisplayValue(/./)).toBeNull();
  expect(screen.getByRole("status").textContent).toBe(
    "Sam Demo is on the staff now.",
  );
  expect(api.to("POST /api/admin/staff")[1]?.body).toBe(
    '{"name":"Sam Demo","email":"sam@example.test","password":"blue-lamp-42"}',
  );
});

test("a removed person comes back by email", async () => {
  const api = await open("admin", "/about");
  api.on("GET /api/admin/staff", people(), people(sam));
  api.on(
    "POST /api/admin/staff/former",
    () =>
      problemAnswer(400, "Some fields need a second look.", [
        {
          field: "email",
          code: "invalid",
          detail: "Nobody with that email was on the staff.",
        },
      ]),
    () => Response.json(sam),
  );
  await userEvent.click(await screen.findByRole("link", { name: "People" }));
  const form = await screen.findByRole("form", {
    name: "Bring someone back to the staff",
  });
  await userEvent.type(
    within(form).getByLabelText("Email"),
    "sam@example.test",
  );
  const send = within(form).getByRole("button", { name: "Bring them back" });

  await userEvent.click(send);
  expect(
    await within(form).findByText("Nobody with that email was on the staff."),
  ).toBeDefined();
  await userEvent.click(send);

  expect(await screen.findByText("Sam Demo")).toBeDefined();
  expect(screen.getByRole("status").textContent).toBe(
    "Sam Demo is on the staff now.",
  );
  expect(within(form).queryByDisplayValue(/./)).toBeNull();
  expect(api.to("POST /api/admin/staff/former")[1]?.body).toBe(
    '{"email":"sam@example.test"}',
  );
});

// Each of these reads runs when its page opens.
test.each([
  ["/staff/orders", "GET /api/staff/orders", "staff"],
  ["/staff/orders/one", "GET /api/staff/orders/one", "staff"],
  ["/staff/people", "GET /api/admin/staff", "admin"],
] as const)(
  "a lost role empties %s after the first refusal",
  async (where, route, role) => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
    api.on(
      "GET /api/me",
      () => accountAnswer("Sam Demo", role),
      () => accountAnswer("Sam Demo", "customer"),
    );
    api.on(route, () => problemAnswer(403, "Your account can't do that."));
    await show(where);

    expect(await screen.findByText("There's nothing here.")).toBeDefined();
    expect(screen.queryByRole("navigation", { name: "Staff" })).toBeNull();
    expect(document.title).toBe("TraceXact");
  },
);

test.each([
  ["POST /api/admin/staff", "Make the account"],
  ["POST /api/admin/staff/former", "Bring them back"],
  ["DELETE /api/admin/staff/sam", "Yes"],
])("a refused %s asks for the role again", async (route, button) => {
  const api = fakeApi();
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
  api.on(
    "GET /api/me",
    () => accountAnswer("Ada Demo", "admin"),
    () => accountAnswer("Ada Demo", "customer"),
  );
  api.on("GET /api/admin/staff", people(sam));
  api.on(route, () => problemAnswer(403, "Your account can't do that."));
  await show("/staff/people");
  await userEvent.click(await screen.findByRole("button", { name: "Remove" }));

  await userEvent.click(screen.getByRole("button", { name: button }));

  expect(await screen.findByText("There's nothing here.")).toBeDefined();
  expect(screen.queryByRole("navigation", { name: "Staff" })).toBeNull();
});
