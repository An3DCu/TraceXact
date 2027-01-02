import { useQuery } from "@tanstack/react-query";
import { fetchMe } from "./account";
import { queryClient } from "./queryClient";
import { ok } from "./request";
import { useSession } from "./session";

const meKey = ["account", "me"];

/** This hook reads the signed-in account. The header asks for it on every page. */
export function useMe() {
  return useQuery({
    queryKey: meKey,
    queryFn: fetchMe,
    enabled: useSession() === "signedIn",
  });
}

/**
 * This function checks an answer of a staff route or an admin route. A 403 can mean that the account
 * has lost its role. The app then asks for the role again.
 */
export async function okForRole(response: Response): Promise<Response> {
  if (response.status === 403) {
    void queryClient.invalidateQueries({ queryKey: meKey });
  }

  return ok(response);
}
