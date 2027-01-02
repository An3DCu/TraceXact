import { QueryClientProvider } from "@tanstack/react-query";
import { render, screen } from "@testing-library/react";
import type { ComponentProps } from "react";
import { createMemoryRouter, RouterProvider } from "react-router";
import { expect, test, vi } from "vitest";
import { queryClient } from "../src/api/queryClient";
import { Frame } from "../src/components/Frame";
import { PageError } from "../src/pages/page-error/PageError";
import { routes } from "../src/routes";

const footer =
  "TraceXact is a made-up shop for a portfolio project. Its checkout takes no money.";

function show(router: ComponentProps<typeof RouterProvider>["router"]): void {
  render(
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
    </QueryClientProvider>,
  );
}

function open(path: string): void {
  show(createMemoryRouter(routes, { initialEntries: [path] }));
}

test.each(["/", "/nope"])("%s has the header and the footer", (path) => {
  open(path);

  const home = screen.getByRole("link", { name: "TraceXact" });
  expect(home.getAttribute("href")).toBe("/");
  expect(screen.getByRole("contentinfo").textContent).toBe(footer);
});

test("an unknown address shows the not-found text", () => {
  open("/no-such-page");

  expect(
    screen.getByRole("heading", { level: 1, name: "There's nothing here." }),
  ).toBeDefined();
});

test("home shows its heading, its line and the way to the catalog", () => {
  open("/");

  expect(
    screen.getByRole("heading", { level: 1, name: "Laser engraving to order" }),
  ).toBeDefined();
  expect(
    screen.getByText("Pick a piece and give it a line of your own."),
  ).toBeDefined();
  expect(
    screen.getByRole("link", { name: "See the catalog" }).getAttribute("href"),
  ).toBe("/catalog");
});

test("the tab reads TraceXact", () => {
  document.title = "";
  open("/nope");

  expect(document.title).toBe("TraceXact");
});

test("a page that throws shows one line inside the frame", () => {
  const secret = "SQLSTATE[42S02] table missing";
  function Broken(): never {
    throw new Error(secret);
  }
  // React logs the thrown error. The test keeps the console quiet.
  const quiet = vi.spyOn(console, "error").mockImplementation(() => undefined);
  const router = createMemoryRouter([
    {
      path: "/",
      element: <Frame />,
      children: [
        {
          errorElement: <PageError />,
          children: [{ index: true, element: <Broken /> }],
        },
      ],
    },
  ]);

  show(router);
  quiet.mockRestore();

  expect(
    screen.getByText("This page couldn't load. Reload it to try again."),
  ).toBeDefined();
  expect(screen.getByRole("contentinfo").textContent).toBe(footer);
  expect(document.body.textContent).not.toContain(secret);
});

test("every page sits under the error line", () => {
  const pages = routes[0]?.children?.[0];

  expect(pages?.errorElement).toEqual(<PageError />);
  expect(pages?.children?.map((route) => route.path ?? "index")).toEqual([
    "index",
    "catalog",
    "catalog/:id",
    "portfolio",
    "team",
    "about",
    "cart",
    "checkout",
    "thanks",
    "orders",
    "orders/:id",
    "staff/orders",
    "staff/orders/:id",
    "staff/people",
    "sign-in",
    "register",
    "forgot-password",
    "reset-password",
    "account",
    "*",
  ]);
  expect(routes.map((route) => route.path)).toEqual(["/", "/pay/:id"]);
  expect(routes[1]?.errorElement).toEqual(<PageError />);
});

test("a broken frame shows the line without the error's text", () => {
  const secret = "frame failed with a secret";
  function BrokenFrame(): never {
    throw new Error(secret);
  }
  const quiet = vi.spyOn(console, "error").mockImplementation(() => undefined);
  const router = createMemoryRouter([
    { ...routes[0], path: "/", element: <BrokenFrame /> },
  ]);

  show(router);
  quiet.mockRestore();

  expect(
    screen.getByText("This page couldn't load. Reload it to try again."),
  ).toBeDefined();
  expect(document.body.textContent).not.toContain(secret);
});
