import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Account } from "./account";
import { okForRole } from "./me";
import { authed, json } from "./request";

// The shape comes from StaffAccounts in docs/openapi.yaml.

const peopleKey = ["account", "people"];

/** This hook reads the staff accounts again each time the page opens. */
export function usePeople() {
  return useQuery({
    queryKey: peopleKey,
    queryFn: async () => {
      const response = await okForRole(await authed("/api/admin/staff"));

      return ((await response.json()) as { items: Account[] }).items;
    },
    refetchOnMount: "always",
  });
}

/**
 * This hook gives a change the parts that read the list again. A read still on its way may be too old
 * and gets canceled. An answer can get lost after the API made the change. The list is then the only
 * place that shows it. A failure shows at once. Only a success waits for the list.
 */
function useReadAgain() {
  const client = useQueryClient();

  async function readAgain() {
    await client.cancelQueries({ queryKey: peopleKey });
    await client.invalidateQueries({ queryKey: peopleKey });
  }

  return {
    onSuccess: readAgain,
    onError: () => {
      void readAgain();
    },
  };
}

/** This hook makes a staff account. gcTime 0 drops the sent password once the page is gone. */
export function useAddStaff() {
  return useMutation({
    mutationFn: async (fields: {
      name: string;
      email: string;
      password: string;
    }) => {
      const response = await authed("/api/admin/staff", json(fields));

      return (await (await okForRole(response)).json()) as Account;
    },
    gcTime: 0,
    ...useReadAgain(),
  });
}

/** This hook brings back a person who was removed from the staff. */
export function useBringBack() {
  return useMutation({
    mutationFn: async (email: string) => {
      const response = await authed("/api/admin/staff/former", json({ email }));

      return (await (await okForRole(response)).json()) as Account;
    },
    ...useReadAgain(),
  });
}

/** This hook takes a person off the staff. */
export function useRemoveStaff() {
  return useMutation({
    mutationFn: async (id: string) => {
      const path = `/api/admin/staff/${encodeURIComponent(id)}`;
      await okForRole(await authed(path, { method: "DELETE" }));
    },
    ...useReadAgain(),
  });
}
