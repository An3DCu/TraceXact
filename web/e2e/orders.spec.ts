import { randomUUID } from "node:crypto";
import { expect, test as base, type Page } from "@playwright/test";

/** Each test fails when the browser's console shows an error. */
const test = base.extend({
  page: async ({ page }, runTest) => {
    const errors: string[] = [];
    page.on("console", (message) => {
      if (message.type() === "error") {
        errors.push(message.text());
      }
    });
    page.on("pageerror", (error) => {
      errors.push(error.message);
    });
    await runTest(page);
    expect(errors).toEqual([]);
  },
});

test("a guest fills a cart, registers and pays", async ({ page }) => {
  await fillCart(page);
  await registerFromCart(page);
  await checkOut(page);

  await page.getByLabel("Card number").fill("4242 4242 4242 4242");
  await page.getByRole("button", { name: "Pay 29.00 EUR" }).click();
  await expect(page).toHaveURL("/thanks");
  await expect(page.getByRole("link", { name: "Cart" })).toHaveText("Cart");

  await page.getByRole("link", { name: "See your orders" }).click();
  await expectOneOrder(page, "Paid");
});

test("a declined payment leaves the cart full", async ({ page }) => {
  await fillCart(page);
  await registerFromCart(page);
  await checkOut(page);

  await page.getByRole("button", { name: "Decline" }).click();
  await expect(page).toHaveURL("/cart");
  await expect(
    page.getByText("The payment was declined. Your cart is still here."),
  ).toBeVisible();
  await expect(page.getByText("Happy 30")).toBeVisible();

  await page.getByRole("link", { name: "Your account" }).click();
  await page.getByRole("link", { name: "Your orders" }).click();
  await expectOneOrder(page, "Payment declined");
});

async function fillCart(page: Page) {
  await page.goto("/catalog");
  await page.getByRole("link", { name: "Coaster" }).click();
  await page.getByLabel("Your text").fill("Happy 30");
  await page.getByLabel("Quantity").selectOption("2");
  await page.getByRole("button", { name: "Add to cart" }).click();
  await page.getByRole("link", { name: "See your cart" }).click();
  await expect(page.getByText("29.00 EUR")).toBeVisible();
}

/** Each run makes new accounts. A second run on the same database works too. */
async function registerFromCart(page: Page) {
  await page.getByRole("link", { name: "register" }).click();
  await page.getByLabel("Email").fill(`${randomUUID()}@example.test`);
  await page.getByLabel("Password").fill(randomUUID());
  await page.getByLabel("Name").fill("Casey Demo");
  await page.getByRole("button", { name: "Register" }).click();
  await expect(page).toHaveURL("/cart");
}

async function checkOut(page: Page) {
  await page.getByRole("link", { name: "Continue to delivery" }).click();
  await page.getByLabel("Name").fill("Casey Demo");
  await page.getByLabel("Street").fill("Test Street 1");
  await page.getByLabel("Postal code").fill("10000");
  await page.getByLabel("City").fill("Testville");
  await page.getByLabel("Country").fill("Testland");
  await page.getByLabel("Phone").fill("+1 555 0100");
  await page.getByRole("button", { name: "Continue to payment" }).click();
  await expect(
    page.getByRole("heading", { name: "TraceXact test payment" }),
  ).toBeVisible();
}

async function expectOneOrder(page: Page, status: string) {
  await expect(page).toHaveURL("/orders");
  const orders = page.getByRole("main").getByRole("listitem");
  await expect(orders).toHaveCount(1);
  await expect(orders).toContainText('Coaster "Happy 30" x2');
  await expect(orders).toContainText("29.00 EUR");
  await expect(orders.getByText(status, { exact: true })).toBeVisible();
}
