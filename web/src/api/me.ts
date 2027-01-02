import { useQuery } from "@tanstack/react-query";
import { fetchMe } from "./account";
import { useSession } from "./session";

/** This hook reads the signed-in account. The header asks for it on every page. */
export function useMe() {
  return useQuery({
    queryKey: ["account", "me"],
    queryFn: fetchMe,
    enabled: useSession() === "signedIn",
  });
}
