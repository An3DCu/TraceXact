/** This interface holds one field's problem in the API's own words. */
export interface FieldProblem {
  field: string;
  code: string;
  detail: string;
}

export const UNREACHABLE = "The shop can't be reached. Try again in a moment.";

/**
 * This class is an answer from the API that wasn't a success. The title is null when the body
 * held no problem.
 */
export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly title: string | null,
    readonly problems: FieldProblem[],
  ) {
    super(title ?? `The API answered ${String(status)}.`);
  }
}

/** No answer came back at all. */
export class NoAnswer extends Error {}

/** A 401 needed a refresh and the refresh got no usable answer. It never retries. */
export class RefreshFailed extends Error {}

export async function toApiError(response: Response): Promise<ApiError> {
  let body: unknown = null;

  try {
    body = await response.json();
  } catch {
    // nginx answers some failures with HTML. The app then shows its own line.
  }

  if (typeof body !== "object" || body === null) {
    return new ApiError(response.status, null, []);
  }

  const { title, problems } = body as { title?: unknown; problems?: unknown };

  return new ApiError(
    response.status,
    typeof title === "string" ? title : null,
    Array.isArray(problems) ? problems.filter(isFieldProblem) : [],
  );
}

function isFieldProblem(value: unknown): value is FieldProblem {
  if (typeof value !== "object" || value === null) {
    return false;
  }

  const { field, code, detail } = value as Record<string, unknown>;

  return (
    typeof field === "string" &&
    typeof code === "string" &&
    typeof detail === "string"
  );
}

/**
 * This function gives the line a form shows for a failure. The API's own title wins when it sent
 * one.
 */
export function failureLine(error: unknown): string {
  return error instanceof ApiError && error.title !== null
    ? error.title
    : UNREACHABLE;
}
