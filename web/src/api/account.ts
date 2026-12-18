import { NoAnswer, RefreshFailed, toApiError } from "./problem";
import {
  csrfToken,
  currentToken,
  refresh,
  signedIn,
  signedOut,
} from "./session";

export type Role = "customer" | "staff" | "admin";

export interface Account {
  id: string;
  email: string;
  name: string;
  role: Role;
}

async function send(path: string, init: RequestInit): Promise<Response> {
  try {
    return await fetch(path, init);
  } catch (error) {
    throw new NoAnswer("No answer came back.", { cause: error });
  }
}

function json(body: unknown): RequestInit {
  return {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(body),
  };
}

function withToken(init: RequestInit): RequestInit {
  const headers = new Headers(init.headers);
  const token = currentToken();

  if (token !== null) {
    headers.set("Authorization", `Bearer ${token}`);
  }

  return { ...init, headers };
}

/**
 * This function sends a request with the access token. A 401 gets one refresh and one retry. A
 * refresh with no usable answer stops there. The visitor stays signed in.
 */
async function authed(path: string, init: RequestInit = {}): Promise<Response> {
  const response = await send(path, withToken(init));

  if (response.status !== 401) {
    return response;
  }

  const outcome = await refresh();

  if (outcome === "refreshed") {
    return send(path, withToken(init));
  }

  if (outcome === "failed") {
    throw new RefreshFailed("The refresh got no usable answer.");
  }

  return response;
}

async function ok(response: Response): Promise<Response> {
  if (!response.ok) {
    throw await toApiError(response);
  }

  return response;
}

async function signIn(response: Response): Promise<void> {
  const body = (await (await ok(response)).json()) as { access_token: string };
  signedIn(body.access_token);
}

export async function logIn(fields: {
  email: string;
  password: string;
}): Promise<void> {
  await signIn(await send("/api/auth/login", json(fields)));
}

export async function register(fields: {
  email: string;
  password: string;
  name: string;
}): Promise<void> {
  await signIn(await send("/api/auth/register", json(fields)));
}

export async function logOut(): Promise<void> {
  const csrf = csrfToken();
  const response = await authed("/api/auth/logout", {
    method: "POST",
    headers: csrf === null ? {} : { "X-CSRF-Token": csrf },
  });

  // A 401 here means the refresh found the chain dead. The API already cleared the cookies.
  if (response.status !== 401) {
    await ok(response);
  }

  signedOut();
}

export async function fetchMe(): Promise<Account> {
  const response = await ok(await authed("/api/me"));

  return (await response.json()) as Account;
}
