import { QueryClientProvider } from "@tanstack/react-query";
import { act, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createMemoryRouter, RouterProvider } from "react-router";
import { expect, test } from "vitest";
import { queryClient } from "../src/api/queryClient";
import { currentState, startSession } from "../src/api/session";
import { routes } from "../src/routes";
import { csrf, fakeApi, problemAnswer, signedInAnswer } from "./fakeApi";

async function open(where: string) {
  await startSession();
  const router = createMemoryRouter(routes, { initialEntries: [where] });
  render(
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
    </QueryClientProvider>,
  );

  return router;
}

function done() {
  return new Response(null, { status: 204 });
}

test("the sign-in page leads to a link by mail", async () => {
  const api = fakeApi();
  api.on(
    "POST /api/auth/forgot-password",
    () =>
      problemAnswer(400, "Some fields need a second look.", [
        {
          field: "email",
          code: "invalid",
          detail: "That doesn't look like an email.",
        },
      ]),
    done,
  );
  await open("/sign-in");
  await userEvent.click(
    await screen.findByRole("link", { name: "Forgot your password?" }),
  );
  expect(document.title).toBe("Forgot your password? · TraceXact");
  const send = screen.getByRole("button", { name: "Send me a link" });
  await userEvent.type(screen.getByLabelText("Email"), "casey@example.test");

  await userEvent.click(send);
  expect(
    await screen.findByText("That doesn't look like an email."),
  ).toBeDefined();
  await userEvent.click(send);

  expect(
    await screen.findByText(
      "If we know that email you get a link in a few minutes.",
    ),
  ).toBeDefined();
  expect(screen.getByRole("status").textContent).toContain("If we know");
  expect(screen.queryByLabelText("Email")).toBeNull();
  expect(api.to("POST /api/auth/forgot-password")[1]?.body).toBe(
    '{"email":"casey@example.test"}',
  );
});

test("a link's token goes out with the new password and leads to sign-in", async () => {
  const api = fakeApi();
  api.on(
    "POST /api/auth/reset-password",
    () =>
      problemAnswer(400, "Some fields need a second look.", [
        {
          field: "password",
          code: "too_short",
          detail: "Use at least 8 characters!",
        },
      ]),
    done,
  );
  const router = await open("/reset-password#the-token");
  expect(document.title).toBe("Set a new password · TraceXact");
  const field = await screen.findByLabelText("New password");
  expect(field.getAttribute("type")).toBe("password");
  await userEvent.type(field, "battery staple");
  const set = screen.getByRole("button", { name: "Set the password" });

  await userEvent.click(set);
  expect(await screen.findByText("Use at least 8 characters!")).toBeDefined();
  await userEvent.click(set);

  expect(await screen.findByText("Your new password works now.")).toBeDefined();
  expect(router.state.location.pathname + router.state.location.hash).toBe(
    "/sign-in",
  );
  // The line goes once the visitor has tried to sign in.
  api.on("POST /api/auth/login", () =>
    problemAnswer(401, "Wrong email or password."),
  );
  await userEvent.click(screen.getByRole("button", { name: "Sign in" }));
  expect(await screen.findByText("Wrong email or password.")).toBeDefined();
  expect(screen.queryByText("Your new password works now.")).toBeNull();
  expect(api.to("POST /api/auth/reset-password")[1]?.body).toBe(
    '{"token":"the-token","password":"battery staple"}',
  );
});

test("a new password signs this browser out too", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/refresh", () => signedInAnswer("token-1"));
  api.on("POST /api/auth/reset-password", done);
  document.cookie = `tx_csrf=${csrf}; path=/`;
  await open("/reset-password#the-token");
  expect(currentState()).toBe("signedIn");
  await userEvent.type(
    await screen.findByLabelText("New password"),
    "battery staple",
  );

  await userEvent.click(
    screen.getByRole("button", { name: "Set the password" }),
  );

  expect(await screen.findByText("Your new password works now.")).toBeDefined();
  expect(currentState()).toBe("signedOut");
});

test("a dead link leads to a new one and another link starts afresh", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/reset-password", () =>
    problemAnswer(400, "This link doesn't work any more."),
  );
  const router = await open("/reset-password");
  expect(
    await screen.findByText(/This link doesn't work any more\./),
  ).toBeDefined();
  expect(api.to("POST /api/auth/reset-password")).toHaveLength(0);

  await act(() => router.navigate("/reset-password#old"));
  await userEvent.type(
    await screen.findByLabelText("New password"),
    "battery staple",
  );
  await userEvent.click(
    screen.getByRole("button", { name: "Set the password" }),
  );
  expect(
    await screen.findByText(/This link doesn't work any more\./),
  ).toBeDefined();
  expect(screen.queryByLabelText("New password")).toBeNull();

  await act(() => router.navigate("/reset-password#new"));
  await screen.findByLabelText("New password");
  expect(screen.queryByDisplayValue("battery staple")).toBeNull();

  await act(() => router.navigate("/reset-password"));
  await userEvent.click(
    await screen.findByRole("link", { name: "Ask for a new one" }),
  );
  expect(router.state.location.pathname).toBe("/forgot-password");
});

test("too many tries show the API's line and keep the form", async () => {
  const api = fakeApi();
  api.on("POST /api/auth/reset-password", () =>
    problemAnswer(429, "Too many tries."),
  );
  await open("/reset-password#the-token");
  await screen.findByLabelText("New password");

  await userEvent.click(
    screen.getByRole("button", { name: "Set the password" }),
  );

  expect(await screen.findByText("Too many tries.")).toBeDefined();
  expect(screen.getByLabelText("New password")).toBeDefined();
});
