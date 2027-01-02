import { authed, json, ok, send } from "./request";
import { csrfToken, signedIn, signedOut } from "./session";

export type Role = "customer" | "staff" | "admin";

export interface Account {
  id: string;
  email: string;
  name: string;
  role: Role;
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

/** This function asks for a mail with a link. The answer never says whether the email is known. */
export async function askForLink(email: string): Promise<void> {
  await ok(await send("/api/auth/forgot-password", json({ email })));
}

/** This function sets a new password. Every device of the account is signed out then. */
export async function setNewPassword(fields: {
  token: string;
  password: string;
}): Promise<void> {
  await ok(await send("/api/auth/reset-password", json(fields)));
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
