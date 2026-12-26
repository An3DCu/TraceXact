import { useMutation, useQuery } from "@tanstack/react-query";
import { useEffect, useSyncExternalStore } from "react";
import { cleanText, textProblem } from "./engraving";
import {
  addGuestLine,
  dropGuestLines,
  finishMove,
  forgetMove,
  guestLines,
  removeGuestLine,
  setGuestQuantity,
  startMove,
  useGuestLines,
  type GuestLine,
} from "./guestCart";
import { ApiError } from "./problem";
import { queryClient } from "./queryClient";
import { authed, json, ok } from "./request";
import { currentState, currentTurn, useSession } from "./session";
import { useCatalog } from "./shop";

// The shapes come from Cart in docs/openapi.yaml.

export interface CartLine {
  id: string;
  item: { id: string; name: string; price_cents: number };
  text: string;
  quantity: number;
}

export interface Cart {
  lines: CartLine[];
  delivery_cents: number;
  total_cents: number;
}

/** This is the API's delivery fee. A guest's cart is added up in the browser. */
export const deliveryCents = 500;

const cartKey = ["account", "cart"];
const lockName = "tracexact-guest-cart";
export const cartFull = "Your cart is full.";
export const noRoomTitle = "Those lines don't fit in your cart.";
// The changes to one cart run one after another. Their answers then arrive in order.
const scope = { id: "cart" };

async function fetchCart(): Promise<Cart> {
  return (await (await ok(await authed("/api/cart"))).json()) as Cart;
}

/** This function sends a change and keeps the cart it answers with. */
async function change(path: string, init: RequestInit): Promise<void> {
  const turn = currentTurn();
  const cart = (await (await ok(await authed(path, init))).json()) as Cart;

  // Someone else may be signed in by now. This cart isn't theirs.
  if (turn === currentTurn()) {
    // A read that started earlier would put the old cart back.
    await queryClient.cancelQueries({ queryKey: cartKey });
    queryClient.setQueryData(cartKey, cart);
  }
}

/** This function makes the app read the account's cart again. A payment changes it on the server. */
export function forgetCart(): Promise<void> {
  return queryClient.invalidateQueries({ queryKey: cartKey });
}

function useAccountCart(fresh: boolean) {
  return useQuery({
    queryKey: cartKey,
    queryFn: fetchCart,
    enabled: useSession() === "signedIn",
    refetchOnMount: fresh ? "always" : true,
  });
}

/** This hook gives the number of pieces in the cart. It's 0 until the cart is known. */
export function useCartCount(): number {
  const session = useSession();
  const account = useAccountCart(false);
  const guest = useGuestLines();
  const lines = session === "signedIn" ? (account.data?.lines ?? []) : guest;

  return session === "loading"
    ? 0
    : lines.reduce((sum, line) => sum + line.quantity, 0);
}

/**
 * This hook gives the cart the cart page shows. A guest's names and prices come from the catalog.
 */
export function useCart(): { cart: Cart | null; error: unknown } {
  const session = useSession();
  const isGuest = session === "signedOut" || session === "unreachable";
  const account = useAccountCart(true);
  const guest = useGuestLines();
  const catalog = useCatalog({
    enabled: isGuest && guest.length > 0,
    fresh: true,
  });

  const items = isGuest ? catalog.data : undefined;

  useEffect(() => {
    const unknown = guest.filter(
      (line) => items?.every(({ id }) => id !== line.item_id) ?? false,
    );

    if (unknown.length > 0) {
      dropGuestLines(unknown);
    }
  }, [guest, items]);

  if (!isGuest) {
    return { cart: account.data ?? null, error: account.error };
  }

  if (guest.length > 0 && !catalog.isSuccess) {
    return { cart: null, error: catalog.error };
  }

  const lines = guest.flatMap((line) => {
    const item = catalog.data?.find(({ id }) => id === line.item_id);

    return item === undefined
      ? []
      : [
          {
            // The page builds element ids from it. A space would split them.
            id: `${line.item_id}-${encodeURIComponent(line.text)}`,
            item: {
              id: item.id,
              name: item.name,
              price_cents: item.price_cents,
            },
            text: line.text,
            quantity: line.quantity,
          },
        ];
  });
  const delivery = lines.length === 0 ? 0 : deliveryCents;

  return {
    cart: {
      lines,
      delivery_cents: delivery,
      total_cents: lines.reduce(
        (sum, line) => sum + line.item.price_cents * line.quantity,
        delivery,
      ),
    },
    error: null,
  };
}

function guestLine(line: CartLine): GuestLine {
  return { item_id: line.item.id, text: line.text, quantity: line.quantity };
}

/**
 * This hook adds a line. The text is checked here first. A guest never reaches the API. The error
 * has the shape of the API's own.
 */
export function useAddLine() {
  return useMutation({
    scope,
    mutationFn: async (line: GuestLine) => {
      const clean = { ...line, text: cleanText(line.text) };
      const problem = textProblem(clean.text);

      if (problem !== null) {
        throw new ApiError(400, null, [
          { field: "text", code: "invalid", detail: problem },
        ]);
      }

      if (currentState() === "signedIn") {
        await change("/api/cart/lines", json(clean));
      } else if (!addGuestLine(clean)) {
        throw new ApiError(400, cartFull, []);
      }
    },
  });
}

export function useSetQuantity() {
  return useMutation({
    scope,
    mutationFn: async (to: { line: CartLine; quantity: number }) => {
      if (currentState() === "signedIn") {
        await change(
          `/api/cart/lines/${to.line.id}`,
          json({ quantity: to.quantity }, "PATCH"),
        );
      } else {
        setGuestQuantity(guestLine(to.line), to.quantity);
      }
    },
  });
}

export function useRemoveLine() {
  return useMutation({
    scope,
    mutationFn: async (line: CartLine) => {
      if (currentState() === "signedIn") {
        await change(`/api/cart/lines/${line.id}`, { method: "DELETE" });
      } else {
        removeGuestLine(guestLine(line));
      }
    },
  });
}

let moving: Promise<void> | null = null;
let noRoom = false;
const noRoomListeners = new Set<() => void>();

function setNoRoom(next: boolean): void {
  noRoom = next;
  noRoomListeners.forEach((listener) => {
    listener();
  });
}

/** This hook says whether a guest's lines wait because they don't fit in the account's cart. */
export function useGuestLinesWait(): boolean {
  const waits = useSyncExternalStore(
    (listener) => {
      noRoomListeners.add(listener);

      return () => noRoomListeners.delete(listener);
    },
    () => noRoom,
  );
  const guest = useGuestLines();
  const session = useSession();

  return waits && session === "signedIn" && guest.length > 0;
}

/**
 * This hook moves a guest's lines into the account's cart after a sign-in. It tries again when the
 * account's cart changes its number of lines.
 */
export function useGuestCartMove(): void {
  const session = useSession();
  const guest = useGuestLines();
  const accountLines = useAccountCart(false).data?.lines.length;

  useEffect(() => {
    if (session === "signedIn" && guest.length > 0) {
      void moveGuestLines();
    }
  }, [session, guest, accountLines]);
}

/**
 * This function moves the lines. Tabs take turns through a browser lock. The second tab then
 * finds no lines left.
 */
export function moveGuestLines(): Promise<void> {
  moving ??= withLock(moveNow).finally(() => {
    moving = null;
  });

  return moving;
}

async function moveNow(): Promise<void> {
  if (currentState() !== "signedIn") {
    return;
  }

  if (guestLines().length === 0) {
    forgetMove();

    return;
  }

  const move = startMove();

  try {
    await change("/api/cart/merge", json(move));
    finishMove(move);
    setNoRoom(false);

    // Lines added after a kept move get a move of their own.
    await moveNow();
  } catch (error) {
    // A 4xx says the API moved nothing. After any other failure the lines may be there already.
    if (error instanceof ApiError && error.status < 500) {
      forgetMove();
    }

    const refused = refusedLines(error, move.lines);

    if (refused.length > 0) {
      dropGuestLines(refused);

      return moveNow();
    }

    // The lines stay in the browser. The cart page says so only when they don't fit.
    setNoRoom(error instanceof ApiError && error.title === noRoomTitle);
  }
}

/** The API names a wrong line by its place. lines.1.item_id is the item of the second line. */
function refusedLines(error: unknown, lines: GuestLine[]): GuestLine[] {
  const problems = error instanceof ApiError ? error.problems : [];

  return lines.filter((_, place) =>
    problems.some(({ field }) => field.startsWith(`lines.${String(place)}.`)),
  );
}

function withLock(work: () => Promise<void>): Promise<void> {
  // The lock exists only in secure contexts. Without it each tab still moves one at a time.
  if (!("locks" in navigator)) {
    return work();
  }

  return navigator.locks.request(lockName, work);
}

/** Tests start each case with nothing waiting. */
export function resetCart(): void {
  moving = null;
  noRoom = false;
  noRoomListeners.clear();
  forgetMove();
}
