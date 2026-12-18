import { ApiError } from "../../api/problem";

/** This function reads one text field from a submitted form. */
export function text(form: HTMLFormElement, name: string): string {
  const value = new FormData(form).get(name);

  return typeof value === "string" ? value : "";
}

/**
 * This function gives the API's line for one field. The line is undefined when the API sent none.
 */
export function problemFor(error: unknown, field: string): string | undefined {
  if (!(error instanceof ApiError)) {
    return undefined;
  }

  return error.problems.find((problem) => problem.field === field)?.detail;
}
