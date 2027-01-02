import {
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";
import type { OrderLine, OrderState, OrderStep } from "./orders";
import type { Address } from "./payments";
import { okForRole } from "./me";
import { ApiError } from "./problem";
import { authed, json } from "./request";

// The shapes come from StaffOrder, StaffOrderList and StaffOrderPage in docs/openapi.yaml.

export type NextStep = "making" | "sent" | "delivered";

export interface StaffOrder extends OrderState {
  id: string;
  customer: string;
  created_at: string;
  total_cents: number;
}

export interface StaffOrderPage extends StaffOrder {
  delivery_cents: number;
  next_step: NextStep | null;
  lines: OrderLine[];
  address: Address;
  steps: (OrderStep & { by: string | null })[];
}

interface StaffOrderList {
  items: StaffOrder[];
  more: boolean;
}

const ordersKey = ["account", "staff", "orders"];

/** This hook reads a list 50 orders at a time. It reads them again each time the page opens. */
export function useStaffOrders(show: "to_do" | "all") {
  return useInfiniteQuery({
    queryKey: [...ordersKey, show],
    queryFn: async ({ pageParam }) => {
      const query = new URLSearchParams({ show });

      if (pageParam !== null) {
        query.set("after", pageParam);
      }

      const path = `/api/staff/orders?${query.toString()}`;

      return (await (
        await okForRole(await authed(path))
      ).json()) as StaffOrderList;
    },
    initialPageParam: null as string | null,
    getNextPageParam: (last) => (last.more ? last.items.at(-1)?.id : undefined),
    refetchOnMount: "always",
  });
}

export function useStaffOrder(id: string) {
  return useQuery({
    queryKey: [...ordersKey, "one", id],
    queryFn: async () => {
      const path = `/api/staff/orders/${encodeURIComponent(id)}`;

      return (await (
        await okForRole(await authed(path))
      ).json()) as StaffOrderPage;
    },
    refetchOnMount: "always",
  });
}

/**
 * This hook moves an order one step on. Someone else may have moved it first. The API then answers
 * 409 and the page reads the order again.
 */
export function useMoveOrder(id: string) {
  const client = useQueryClient();
  const key = [...ordersKey, "one", id];

  return useMutation({
    // An older answer that is still on its way must not overwrite the step.
    onMutate: () => client.cancelQueries({ queryKey: key }),
    mutationFn: async (step: NextStep) => {
      const path = `/api/staff/orders/${encodeURIComponent(id)}/step`;
      const response = await authed(path, json({ step }));

      return (await (await okForRole(response)).json()) as StaffOrderPage;
    },
    onSuccess: (order) => {
      client.setQueryData(key, order);
    },
    onError: async (error) => {
      if (error instanceof ApiError && error.status === 409) {
        await client.invalidateQueries({ queryKey: key });
      }
    },
  });
}
