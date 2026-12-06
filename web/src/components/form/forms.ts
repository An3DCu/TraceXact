import { ApiError } from "../../api/problem";

/** Reads one text field from a submitted form. */
export function text(form: HTMLFormElement, name: string): string {
  const value = new FormData(form).get(name);

  return typeof value === "string" ? value : "";
}

/** The API's line for one field. It's undefined when the API sent none. */
export function problemFor(error: unknown, field: string): string | undefined {
  if (!(error instanceof ApiError)) {
    return undefined;
  }

  return error.problems.find((problem) => problem.field === field)?.detail;
}
