import { NoAnswer, RefreshFailed, toApiError } from "./problem";
import { currentToken, refresh } from "./session";

export async function send(path: string, init: RequestInit): Promise<Response> {
  try {
    return await fetch(path, init);
  } catch (error) {
    throw new NoAnswer("No answer came back.", { cause: error });
  }
}

export function json(body: unknown, method = "POST"): RequestInit {
  return {
    method,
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
export async function authed(
  path: string,
  init: RequestInit = {},
): Promise<Response> {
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

export async function ok(response: Response): Promise<Response> {
  if (!response.ok) {
    throw await toApiError(response);
  }

  return response;
}
