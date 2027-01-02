import { useQuery } from "@tanstack/react-query";
import type { Address } from "./payments";
import { authed, ok } from "./request";
import { useSession } from "./session";

// The shapes come from Order, OrderStep and OrderWithAddress in docs/openapi.yaml.

/** This is how far an order has come. The status is about the payment. The step comes after it. */
export interface OrderState {
  status: "pending" | "paid" | "failed" | "expired";
  step: "making" | "sent" | "delivered" | null;
  ended_by: "time" | "newer_order" | "no_page" | null;
}

export interface OrderLine {
  name: string;
  text: string;
  quantity: number;
  price_cents: number;
}

export interface Order extends OrderState {
  id: string;
  created_at: string;
  lines: OrderLine[];
  delivery_cents: number;
  total_cents: number;
  payment_url: string | null;
}

export type TimelineWord =
  | "ordered"
  | "paid"
  | "declined"
  | "timed_out"
  | "replaced"
  | "no_page"
  | "making"
  | "sent"
  | "delivered";

export interface OrderStep {
  step: TimelineWord;
  at: string;
}

export interface OrderWithAddress extends Order {
  address: Address;
  steps: OrderStep[];
}

/** This hook reads the newest orders again each time the page opens. */
export function useOrders() {
  return useQuery({
    queryKey: ["account", "orders"],
    queryFn: async () => {
      const response = await ok(await authed("/api/orders"));

      return ((await response.json()) as { items: Order[] }).items;
    },
    enabled: useSession() === "signedIn",
    refetchOnMount: "always",
  });
}

/** This hook reads one order with its timeline again each time the page opens. */
export function useOrder(id: string) {
  return useQuery({
    queryKey: ["account", "orders", id],
    queryFn: async () => {
      const path = `/api/orders/${encodeURIComponent(id)}`;

      return (await (await ok(await authed(path))).json()) as OrderWithAddress;
    },
    enabled: useSession() === "signedIn",
    refetchOnMount: "always",
  });
}
