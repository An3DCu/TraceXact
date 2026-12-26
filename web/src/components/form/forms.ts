import { ApiError } from "../../api/problem";

/** This function reads one text field from a submitted form. */
export function text(form: HTMLFormElement, name: string): string {
  const value = new FormData(form).get(name);

  return typeof value === "string" ? value : "";
}

/**
 * This function gives the API's line for one field. The line is undefined when the API sent none.
 */
export function problemFor(error: unknown, field: string): string | undefined {
  if (!(error instanceof ApiError)) {
    return undefined;
  }

  return error.problems.find((problem) => problem.field === field)?.detail;
}

/** This is what the cart page's links to sign-in and register carry. */
export const fromCart = { from: "cart" };

/** This is what the test payment page carries to the cart after a decline. */
export const declined = { payment: "declined" };

/** This function says whether the customer came to the cart from a declined payment. */
export function wasDeclined(state: unknown): boolean {
  return (
    typeof state === "object" &&
    state !== null &&
    "payment" in state &&
    state.payment === declined.payment
  );
}

/** This is what the orders page carries to sign-in. */
export const fromOrders = { from: "orders" };

/** This is what the test payment page carries to sign-in. */
export function fromPayment(id: string) {
  return { from: "payment", id };
}

/**
 * This function gives the page that follows sign-in or register. A customer who came from the cart,
 * the orders or a payment goes back to it.
 */
export function afterSignIn(state: unknown): string {
  if (typeof state !== "object" || state === null) {
    return "/account";
  }

  const { from, id } = state as { from?: unknown; id?: unknown };

  if (from === "payment" && typeof id === "string") {
    return `/pay/${encodeURIComponent(id)}`;
  }

  if (from === fromOrders.from) {
    return "/orders";
  }

  return from === fromCart.from ? "/cart" : "/account";
}
