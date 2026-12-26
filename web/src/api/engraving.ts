/**
 * This file holds the rule for the line the laser draws. The API checks the same rule in
 * CartRules.php. Tests on both sides read the cases in api/tests/Support/engraving-cases.json.
 */

export const textLimit = 30;

const allowed = /^(?:(?=\p{L})\p{Script=Latin}|[0-9 .,'\-&!?])+$/u;
const anySpaces = /[\p{Z}\t\n\v\f\r\u0085]+/gu;

/**
 * This function cleans a text the way the API does. Curly apostrophes become straight. A run of
 * spaces becomes one. It also joins a letter that was typed in two parts.
 */
export function cleanText(text: string): string {
  return text
    .normalize("NFC")
    .replace(/[\u2018\u2019]/g, "'")
    .replace(anySpaces, " ")
    .replace(/^ | $/g, "");
}

/** This function gives the API's line for a cleaned text. It's null when the text passes. */
export function textProblem(text: string): string | null {
  if (text === "") {
    return "Write your text.";
  }

  if (!allowed.test(text)) {
    return "Use letters, numbers, spaces and . , ' - & ! ?";
  }

  return Array.from(text).length > textLimit
    ? "Use at most 30 characters."
    : null;
}
