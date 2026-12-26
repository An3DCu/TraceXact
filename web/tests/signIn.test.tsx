import { QueryClientProvider } from "@tanstack/react-query";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createMemoryRouter, RouterProvider } from "react-router";
import { expect, test } from "vitest";
import { queryClient } from "../src/api/queryClient";
import { currentState, startSession } from "../src/api/session";
import { routes } from "../src/routes";
import {
  accountAnswer,
  csrf,
  deadChainAnswer,
  fakeApi,
  heldAnswer,
  noNetwork,
  problemAnswer,
  signedInAnswer,
} from "./fakeApi";

function open(path: string) {
  const router = createMemoryRouter(routes, { initialEntries: [path] });
  render(
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
    </QueryClientProvider>,
  );

  return router;
}

async function signedInAs(api: ReturnType<typeof fakeApi>, name?: string) {
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
  api.on("GET /api/me", () => accountAnswer(name));
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await startSession();
}

async function fill(label: string, value: string) {
  await userEvent.type(screen.getByLabelText(label), value);
}

test("signing in lands on the account page with the account's details", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/login", () => signedInAnswer("token-1"));
  api.on("GET /api/me", () => accountAnswer());
  await startSession();
  const router = open("/sign-in");

  await fill("Email", "casey@example.test");
  await fill("Password", "a long enough password");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));

  expect(await screen.findByText("casey@example.test")).toBeDefined();
  expect(router.state.location.pathname).toBe("/account");
  expect(screen.getByText("Customer")).toBeDefined();
  expect(screen.getByRole("link", { name: "Your account" })).toBeDefined();
  expect(JSON.parse(api.to("POST /api/auth/login")[0]?.body ?? "")).toEqual({
    email: "casey@example.test",
    password: "a long enough password",
  });
});

test("the token reaches no storage and no URL", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/login", () => signedInAnswer("token-secret"));
  api.on("GET /api/me", () => accountAnswer());
  await startSession();
  const router = open("/sign-in");

  await fill("Email", "casey@example.test");
  await fill("Password", "a long enough password");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));
  await screen.findByText("casey@example.test");

  expect(localStorage.length).toBe(0);
  expect(sessionStorage.length).toBe(0);
  expect(document.cookie).not.toContain("token-secret");
  expect(router.state.location.search + router.state.location.hash).toBe("");
  expect(api.calls.every((call) => !call.path.includes("token-secret"))).toBe(
    true,
  );
});

test("a wrong password shows the API's line above the button", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/login", () =>
    problemAnswer(401, "Wrong email or password."),
  );
  await startSession();
  open("/sign-in");

  await fill("Email", "casey@example.test");
  await fill("Password", "not the right one");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));

  expect((await screen.findByRole("alert")).textContent).toBe(
    "Wrong email or password.",
  );
  expect(currentState()).toBe("signedOut");
});

test("the button takes no second click while a request is out", async () => {
  const api = fakeApi();
  const login = heldAnswer();
  api.on("POST /api/auth/login", login.answer);
  await startSession();
  open("/sign-in");

  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));
  const button = screen.getByRole("button", { name: "Sign in" });

  expect(button.hasAttribute("disabled")).toBe(true);
  await login.reply(problemAnswer(401, "Wrong email or password."));
  await waitFor(() => {
    expect(button.hasAttribute("disabled")).toBe(false);
  });
});

test("register shows each field's line under its field", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/register", () =>
    problemAnswer(400, "Some fields need a second look.", [
      { field: "name", code: "missing", detail: "Write a name." },
    ]),
  );
  await startSession();
  open("/register");

  await userEvent.click(screen.getByRole("button", { name: "Register" }));

  const name = screen.getByLabelText("Name");
  expect(await screen.findByText("Write a name.")).toBeDefined();
  expect(name.getAttribute("aria-invalid")).toBe("true");
  expect(name.getAttribute("aria-describedby")).toBe("field-name-problem");
  expect(screen.getByRole("alert").textContent).toBe(
    "Some fields need a second look.",
  );
});

test("a taken email shows its line under the email field only", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/register", () =>
    problemAnswer(409, "That email can't be used."),
  );
  await startSession();
  open("/register");

  await userEvent.click(screen.getByRole("button", { name: "Register" }));

  expect(await screen.findByText("That email can't be used.")).toBeDefined();
  expect(screen.getByLabelText("Email").getAttribute("aria-invalid")).toBe(
    "true",
  );
  expect(screen.queryByRole("alert")).toBeNull();
});

test("the forms leave every check to the API", async () => {
  fakeApi();
  await startSession();
  open("/register");

  expect(
    screen.getByRole("button", { name: "Register" }).closest("form")
      ?.noValidate,
  ).toBe(true);
  expect(screen.getByLabelText("Password").getAttribute("autocomplete")).toBe(
    "new-password",
  );
});

test("a name with markup shows as text", async () => {
  const api = fakeApi();
  await signedInAs(api, "<img src=x onerror=alert(1)>");
  open("/account");

  expect(await screen.findByText("<img src=x onerror=alert(1)>")).toBeDefined();
  expect(document.querySelector("main img")).toBeNull();
});

test("signing out ends the chain, empties the cache and lands on sign-in", async () => {
  const api = fakeApi();
  await signedInAs(api);
  api.on("POST /api/auth/logout", () => new Response(null, { status: 204 }));
  const router = open("/account");
  await screen.findByText("casey@example.test");

  await userEvent.click(screen.getByRole("button", { name: "Sign out" }));

  await waitFor(() => {
    expect(router.state.location.pathname).toBe("/sign-in");
  });
  const logout = api.to("POST /api/auth/logout")[0];
  expect(logout?.headers.get("Authorization")).toBe("Bearer token-1");
  expect(logout?.headers.get("X-CSRF-Token")).toBe(csrf);
  expect(queryClient.getQueryData(["account", "me"])).toBeUndefined();
  expect(screen.getByRole("link", { name: "Sign in" })).toBeDefined();
});

test("sign-out without an answer keeps the visitor signed in", async () => {
  const api = fakeApi();
  await signedInAs(api);
  api.on("POST /api/auth/logout", noNetwork);
  const router = open("/account");
  await screen.findByText("casey@example.test");

  await userEvent.click(screen.getByRole("button", { name: "Sign out" }));

  expect((await screen.findByRole("alert")).textContent).toBe(
    "The shop can't be reached. Try again in a moment.",
  );
  expect(router.state.location.pathname).toBe("/account");
  expect(currentState()).toBe("signedIn");
});

test.each([
  ["a signed-out visitor at /account", false, "/account", "/sign-in"],
  ["a signed-in visitor at /sign-in", true, "/sign-in", "/account"],
  ["a signed-in visitor at /register", true, "/register", "/account"],
])("%s lands on the right page", async (_, signedIn, from, to) => {
  const api = fakeApi();

  if (signedIn) {
    await signedInAs(api);
  } else {
    await startSession();
  }

  const router = open(from);

  await waitFor(() => {
    expect(router.state.location.pathname).toBe(to);
  });
});

test("the header's last link stays empty until the first refresh answers", async () => {
  const api = fakeApi();
  const refreshed = heldAnswer();
  api.on("POST /api/auth/refresh", refreshed.answer);
  document.cookie = `tx_csrf=${csrf}; path=/`;
  const started = startSession();
  open("/no-such-page");

  const header = screen.getByRole("banner");
  expect(
    within(header)
      .getAllByRole("link")
      .map((link) => link.textContent),
  ).toEqual(["TraceXact", "Catalog", "Portfolio", "Team", "About", "Cart"]);

  await refreshed.reply(signedInAnswer("token-1"));
  await started;

  expect(
    await within(header).findByRole("link", { name: "Your account" }),
  ).toBeDefined();
});

test("an unreachable shop shows its line on the account page", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/refresh", noNetwork);
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await startSession();
  const router = open("/account");

  expect(
    await screen.findByText(
      "The shop can't be reached. Try again in a moment.",
    ),
  ).toBeDefined();
  expect(router.state.location.pathname).toBe("/account");
  expect(screen.getByRole("link", { name: "Sign in" })).toBeDefined();
});

test("registering lands on the account page", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/register", () => {
    const answer = signedInAnswer("token-1");

    return new Response(answer.body, { status: 201, headers: answer.headers });
  });
  api.on("GET /api/me", () => accountAnswer("Robin Demo"));
  await startSession();
  const router = open("/register");

  await fill("Email", "casey@example.test");
  await fill("Password", "a long enough password");
  await fill("Name", "Robin Demo");
  await userEvent.click(screen.getByRole("button", { name: "Register" }));

  expect(await screen.findByText("Robin Demo")).toBeDefined();
  expect(router.state.location.pathname).toBe("/account");
  expect(JSON.parse(api.to("POST /api/auth/register")[0]?.body ?? "")).toEqual({
    email: "casey@example.test",
    password: "a long enough password",
    name: "Robin Demo",
  });
});

test("sign-out whose refresh gets no usable answer keeps the visitor signed in", async () => {
  const api = fakeApi();
  api.on(
    "POST /api/auth/refresh",
    () => signedInAnswer("token-1"),
    () => problemAnswer(429, "Too many tries."),
  );
  api.on("GET /api/me", () => accountAnswer());
  api.on("POST /api/auth/logout", () => problemAnswer(401, "Sign in first."));
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await startSession();
  const router = open("/account");
  await screen.findByText("casey@example.test");

  await userEvent.click(screen.getByRole("button", { name: "Sign out" }));

  expect((await screen.findByRole("alert")).textContent).toBe(
    "The shop can't be reached. Try again in a moment.",
  );
  expect(router.state.location.pathname).toBe("/account");
  expect(currentState()).toBe("signedIn");
});

test("sign-out whose refresh finds the chain dead signs out", async () => {
  const api = fakeApi();
  api.on(
    "POST /api/auth/refresh",
    () => signedInAnswer("token-1"),
    deadChainAnswer,
  );
  api.on("GET /api/me", () => accountAnswer());
  api.on("POST /api/auth/logout", () => problemAnswer(401, "Sign in first."));
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await startSession();
  const router = open("/account");
  await screen.findByText("casey@example.test");

  await userEvent.click(screen.getByRole("button", { name: "Sign out" }));

  await waitFor(() => {
    expect(router.state.location.pathname).toBe("/sign-in");
  });
  expect(currentState()).toBe("signedOut");
});

test("a 429 on the account's details sends one request", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
  api.on("GET /api/me", () => problemAnswer(429, "Too many tries."));
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await startSession();
  open("/account");

  await screen.findByRole("button", { name: "Sign out" });
  await waitFor(() => {
    expect(screen.queryByText("Loading")).toBeNull();
  });

  expect(api.to("GET /api/me")).toHaveLength(1);
});

test.each(["/sign-in", "/register", "/account"])(
  "%s shows Loading until the first refresh answers",
  async (path) => {
    const api = fakeApi();
    const refreshed = heldAnswer();
    api.on("POST /api/auth/refresh", refreshed.answer);
    document.cookie = `tx_csrf=${csrf}; path=/`;
    const started = startSession();
    open(path);

    expect(screen.getByText("Loading")).toBeDefined();

    await refreshed.reply(problemAnswer(429, "Too many tries."));
    await started;
  },
);

test.each(["/sign-in", "/register"])(
  "%s shows the unreachable line in place of its form",
  async (path) => {
    const api = fakeApi();
    api.on("POST /api/auth/refresh", noNetwork);
    document.cookie = `tx_csrf=${csrf}; path=/`;
    await startSession();
    open(path);

    expect(
      screen.getByText("The shop can't be reached. Try again in a moment."),
    ).toBeDefined();
    expect(screen.queryByRole("textbox")).toBeNull();
  },
);

test("no password stays in memory after a sign-in", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/login", () => signedInAnswer("token-1"));
  api.on("GET /api/me", () => accountAnswer());
  await startSession();
  open("/sign-in");

  await fill("Email", "casey@example.test");
  await fill("Password", "a long enough password");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));
  await screen.findByText("casey@example.test");

  expect(queryClient.getMutationCache().getAll()).toEqual([]);
});

test("a wrong password leaves no mutation once the page is gone", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/login", () =>
    problemAnswer(401, "Wrong email or password."),
  );
  api.on("GET /api/catalog", () => Response.json({ items: [] }));
  await startSession();
  open("/sign-in");

  await fill("Email", "casey@example.test");
  await fill("Password", "not the right one");
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));
  await screen.findByRole("alert");
  await userEvent.click(screen.getByRole("link", { name: "Catalog" }));
  await screen.findByRole("heading", { level: 1, name: "Catalog" });

  await waitFor(() => {
    expect(queryClient.getMutationCache().getAll()).toEqual([]);
  });
});
