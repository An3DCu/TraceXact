import { useSyncExternalStore } from "react";
import { queryClient } from "./queryClient";

/**
 * This type is the sign-in state of this tab. The access token lives in this module's memory only.
 *
 * loading      the first refresh hasn't answered yet
 * signedIn     the tab holds an access token
 * signedOut    nobody is signed in
 * unreachable  the first refresh got no usable answer. The cookies stay for the next load.
 */
export type SessionState = "loading" | "signedIn" | "signedOut" | "unreachable";

/**
 * This type says how one refresh went.
 *
 * refreshed  a new access token came back
 * ended      the chain is dead or this tab can't refresh. The tab is signed out.
 * failed     no usable answer. The cookies stay and a signed-in tab stays signed in.
 */
export type RefreshOutcome = "refreshed" | "ended" | "failed";

const csrfCookie = "tx_csrf";
const lockName = "tracexact-refresh";
const channelName = "tracexact-session";

let accessToken: string | null = null;
let accountTurn = 0;
let state: SessionState = "loading";
let inFlight: Promise<RefreshOutcome> | null = null;
let channel: BroadcastChannel | null = null;
const listeners = new Set<() => void>();

export function useSession(): SessionState {
  return useSyncExternalStore(subscribe, currentState);
}

export function currentState(): SessionState {
  return state;
}

export function currentToken(): string | null {
  return accessToken;
}

/**
 * This function gives a number that changes at each sign-in and sign-out. A late answer for an
 * earlier account is known by its old number.
 */
export function currentTurn(): number {
  return accountTurn;
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);

  return () => listeners.delete(listener);
}

function setState(next: SessionState): void {
  state = next;
  listeners.forEach((listener) => {
    listener();
  });
}

/** This function reads the CSRF cookie. The API set it next to the HttpOnly refresh cookie. */
export function csrfToken(): string | null {
  for (const part of document.cookie.split("; ")) {
    const [name, ...value] = part.split("=");

    if (name === csrfCookie) {
      const token = value.join("=");

      return token === "" ? null : token;
    }
  }

  return null;
}

/**
 * This function runs once when the app starts. A visitor without the CSRF cookie is signed out
 * without a request.
 */
export async function startSession(): Promise<SessionState> {
  listen();
  await refresh();

  return state;
}

/**
 * This function swaps the refresh cookie for a new access token. Callers in this tab share one
 * request. Tabs take turns through a browser lock where the browser has one.
 */
export function refresh(): Promise<RefreshOutcome> {
  // Every outcome settles the state. A throw anywhere counts as no usable answer.
  inFlight ??= withLock(swap)
    .catch(keepCookies)
    .finally(() => {
      inFlight = null;
    });

  return inFlight;
}

async function swap(): Promise<RefreshOutcome> {
  const csrf = csrfToken();

  if (csrf === null) {
    endHere();

    return "ended";
  }

  const response = await fetch("/api/auth/refresh", {
    method: "POST",
    headers: { "X-CSRF-Token": csrf },
  });

  if (response.ok) {
    const body = (await response.json()) as { access_token?: unknown };

    if (typeof body.access_token !== "string") {
      return keepCookies();
    }

    accessToken = body.access_token;
    setState("signedIn");

    return "refreshed";
  }

  // Only a dead chain gets 401. A 403 means this request can't refresh. Both sign out here.
  if (response.status === 401 || response.status === 403) {
    endHere();

    return "ended";
  }

  return keepCookies();
}

/** A 429, a 5xx or no answer says nothing about the chain. A signed-in tab stays signed in. */
function keepCookies(): RefreshOutcome {
  if (state === "loading") {
    setState("unreachable");
  }

  return "failed";
}

function withLock(
  work: () => Promise<RefreshOutcome>,
): Promise<RefreshOutcome> {
  // The lock exists only in secure contexts. Without it each tab still refreshes one at a time.
  if (!("locks" in navigator)) {
    return work();
  }

  return navigator.locks.request(lockName, work);
}

/** This function is called after sign-in or register. Other tabs hear it and refresh. */
export function signedIn(token: string): void {
  accessToken = token;
  forgetAccount();
  setState("signedIn");
  channel?.postMessage("signed-in");
}

/** This function is called after a sign-out or a new password. Other tabs hear it and drop their tokens. */
export function signedOut(): void {
  endHere();
  channel?.postMessage("signed-out");
}

function endHere(): void {
  accessToken = null;
  forgetAccount();
  setState("signedOut");
}

function listen(): void {
  if (channel !== null || !("BroadcastChannel" in globalThis)) {
    return;
  }

  channel = new BroadcastChannel(channelName);
  channel.onmessage = (event: MessageEvent) => {
    if (event.data === "signed-out") {
      endHere();
    } else if (event.data === "signed-in") {
      // Another tab may have signed in as someone else. No account cached here may show.
      forgetAccount();
      void refresh();
    }
  };
}

/**
 * This function drops everything cached about an account. Only the shop's content stays. Its
 * keys start with "shop". Any other key goes. A key added later goes too. Every mutation goes
 * too. A sign-in's mutation holds the email and the password it sent.
 */
function forgetAccount(): void {
  accountTurn++;
  queryClient.removeQueries({
    predicate: (query) => query.queryKey[0] !== "shop",
  });
  queryClient.getMutationCache().clear();
}

/** Tests start each case from a fresh tab. */
export function resetSession(): void {
  channel?.close();
  channel = null;
  accessToken = null;
  inFlight = null;
  state = "loading";
  listeners.clear();
}
