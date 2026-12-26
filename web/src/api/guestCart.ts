import { useSyncExternalStore } from "react";
import { cleanText, textProblem } from "./engraving";

/** This interface is one line of a guest's cart. Its item and its text name it. */
export interface GuestLine {
  item_id: string;
  text: string;
  quantity: number;
}

/** This interface is a guest's cart on its way into an account. The API knows it by its key. */
export interface GuestMove {
  key: string;
  lines: GuestLine[];
}

export const mostPerLine = 10;
export const mostLines = 20;

const storageKey = "tx_guest_cart";
const moveKey = "tx_guest_move";
const uuid = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/;

const listeners = new Set<() => void>();
let lastRaw: string | null = null;
let lastLines: GuestLine[] = [];
// A browser can refuse localStorage. The lines then last as long as the tab.
let fallback: string | null = null;
let moveFallback: string | null = null;

export function useGuestLines(): GuestLine[] {
  return useSyncExternalStore(subscribe, guestLines);
}

/** This function reads the lines. The same stored text gives the same array. */
export function guestLines(): GuestLine[] {
  const raw = readRaw();

  if (raw !== lastRaw) {
    lastRaw = raw;
    lastLines = parse(raw);
  }

  return lastLines;
}

/**
 * This function adds a line. A line with the same item and text gets the quantity added. It stops
 * at 10.
 *
 * It says whether the cart had room.
 */
export function addGuestLine(line: GuestLine): boolean {
  const lines = guestLines();

  if (lines.some((other) => same(other, line))) {
    write(
      lines.map((other) =>
        same(other, line)
          ? {
              ...other,
              quantity: Math.min(other.quantity + line.quantity, mostPerLine),
            }
          : other,
      ),
    );

    return true;
  }

  if (lines.length >= mostLines) {
    return false;
  }

  write([...lines, line]);

  return true;
}

export function setGuestQuantity(line: GuestLine, quantity: number): void {
  write(
    guestLines().map((other) =>
      same(other, line) ? { ...other, quantity } : other,
    ),
  );
}

export function removeGuestLine(line: GuestLine): void {
  write(guestLines().filter((other) => !same(other, line)));
}

/** This function takes out lines the API would refuse. */
export function dropGuestLines(refused: GuestLine[]): void {
  write(
    guestLines().filter((line) => !refused.some((other) => same(other, line))),
  );
}

/**
 * This function gives the move to send. A move whose answer got lost comes back with its key and
 * its lines. Otherwise the cart as it is now becomes a new move.
 */
export function startMove(): GuestMove {
  const kept = keptMove();

  if (kept !== null) {
    return kept;
  }

  const move = { key: newKey(), lines: guestLines() };

  try {
    localStorage.setItem(moveKey, JSON.stringify(move));
  } catch {
    moveFallback = JSON.stringify(move);
  }

  return move;
}

/** This function forgets a move the API refused. The next try starts a new one. */
export function forgetMove(): void {
  moveFallback = null;

  try {
    localStorage.removeItem(moveKey);
  } catch {
    // A browser that refuses the storage kept nothing there.
  }
}

/**
 * This function takes the moved quantities out of the guest's cart. A line or a quantity added
 * since then stays.
 */
export function finishMove(move: GuestMove): void {
  write(
    guestLines().flatMap((line) => {
      const moved = move.lines.find((other) => same(other, line));
      const left = line.quantity - (moved?.quantity ?? 0);

      return left > 0 ? [{ ...line, quantity: left }] : [];
    }),
  );
  forgetMove();
}

function keptMove(): GuestMove | null {
  let raw = moveFallback;

  try {
    raw = localStorage.getItem(moveKey) ?? moveFallback;
  } catch {
    // The tab's own copy is the only one.
  }

  try {
    const { key, lines } = JSON.parse(raw ?? "{}") as Partial<
      Record<keyof GuestMove, unknown>
    >;

    return typeof key === "string" &&
      uuid.test(key) &&
      Array.isArray(lines) &&
      lines.every(isGuestLine)
      ? { key, lines }
      : null;
  } catch {
    return null;
  }
}

/**
 * This function makes a random UUID of version 4. crypto.randomUUID exists only in secure contexts.
 * This function works in every one.
 */
function newKey(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = ((bytes[6] ?? 0) & 0x0f) | 0x40;
  bytes[8] = ((bytes[8] ?? 0) & 0x3f) | 0x80;
  const hex = Array.from(bytes, (byte) =>
    byte.toString(16).padStart(2, "0"),
  ).join("");

  return hex.replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, "$1-$2-$3-$4-$5");
}

function same(a: GuestLine, b: GuestLine): boolean {
  return a.item_id === b.item_id && a.text === b.text;
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  // The browser tells the other tabs about a change. The tab that made it hears nothing.
  window.addEventListener("storage", listener);

  return () => {
    listeners.delete(listener);
    window.removeEventListener("storage", listener);
  };
}

function readRaw(): string | null {
  try {
    return localStorage.getItem(storageKey) ?? fallback;
  } catch {
    return fallback;
  }
}

function write(lines: GuestLine[]): void {
  const raw = lines.length === 0 ? null : JSON.stringify(lines);
  fallback = null;

  try {
    if (raw === null) {
      localStorage.removeItem(storageKey);
    } else {
      localStorage.setItem(storageKey, raw);
    }
  } catch {
    fallback = raw;
  }

  listeners.forEach((listener) => {
    listener();
  });
}

/** Anyone can edit localStorage. A line the API would refuse is left out. */
function parse(raw: string | null): GuestLine[] {
  let stored: unknown;

  try {
    stored = JSON.parse(raw ?? "[]");
  } catch {
    return [];
  }

  return Array.isArray(stored)
    ? stored.filter(isGuestLine).slice(0, mostLines)
    : [];
}

function isGuestLine(value: unknown): value is GuestLine {
  if (typeof value !== "object" || value === null) {
    return false;
  }

  const { item_id, text, quantity, ...rest } = value as Record<string, unknown>;

  return (
    Object.keys(rest).length === 0 &&
    typeof item_id === "string" &&
    uuid.test(item_id) &&
    typeof text === "string" &&
    cleanText(text) === text &&
    textProblem(text) === null &&
    typeof quantity === "number" &&
    Number.isInteger(quantity) &&
    quantity >= 1 &&
    quantity <= mostPerLine
  );
}
