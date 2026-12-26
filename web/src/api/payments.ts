import { useMutation, useQuery } from "@tanstack/react-query";
import { forgetCart } from "./cart";
import { ApiError } from "./problem";
import { queryClient } from "./queryClient";
import { authed, json, ok } from "./request";
import { useSession } from "./session";

// The shapes come from Address, CheckoutStarted and MockPayment in docs/openapi.yaml.

export interface Address {
  name: string;
  street: string;
  postal_code: string;
  city: string;
  country: string;
  phone: string;
}

export interface MockPayment {
  id: string;
  status: "pending" | "paid" | "failed" | "expired";
  lines: {
    name: string;
    text: string;
    quantity: number;
    price_cents: number;
  }[];
  delivery_cents: number;
  total_cents: number;
  expires_at: string;
}

/** This function turns the cart into an order. It gives the address where the customer pays. */
export async function checkOut(address: Address): Promise<string> {
  const response = await ok(await authed("/api/checkout", json(address)));

  return ((await response.json()) as { payment_url: string }).payment_url;
}

function paymentKey(id: string) {
  return ["account", "payment", id];
}

function paymentPath(id: string): string {
  return `/api/payments/mock/${encodeURIComponent(id)}`;
}

/** This hook reads a test payment again each time its page opens. */
export function useMockPayment(id: string) {
  return useQuery({
    queryKey: paymentKey(id),
    queryFn: async () =>
      (await (await ok(await authed(paymentPath(id)))).json()) as MockPayment,
    enabled: useSession() === "signedIn",
    staleTime: 0,
    gcTime: 0,
  });
}

/**
 * This hook sends a button of the test payment page. The request has no body. The card number
 * never gets here.
 */
export function useMockButton(id: string) {
  return useMutation({
    mutationFn: async (button: "pay" | "decline") => {
      const path = `${paymentPath(id)}/${button}`;
      const answer = await ok(await authed(path, { method: "POST" }));

      return ((await answer.json()) as { status: "paid" | "failed" }).status;
    },
    onSuccess: forgetCart,
    onError: async (error) => {
      // The payment ended in the meantime. The page then says so.
      if (error instanceof ApiError && error.status === 409) {
        await queryClient.invalidateQueries({ queryKey: paymentKey(id) });
      }
    },
  });
}

/**
 * This function gives the path of a payment page of this app. The mock's page is one. Null means
 * the page has an address of its own.
 */
export function pathHere(url: string): string | null {
  const page = new URL(url);

  return page.origin === window.location.origin ? page.pathname : null;
}
