import { useQuery } from "@tanstack/react-query";
import { authed, ok } from "./request";
import { useSession } from "./session";

// The shape comes from Order in docs/openapi.yaml.

export interface Order {
  id: string;
  status: "pending" | "paid" | "failed" | "expired";
  created_at: string;
  lines: {
    name: string;
    text: string;
    quantity: number;
    price_cents: number;
  }[];
  delivery_cents: number;
  total_cents: number;
  payment_url: string | null;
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
