// These are widths in parts of the font size. They sit above the ones in Segoe UI.
const rare = 1.5;
const wide = 1;
const capital = 0.8;
const other = 0.65;
const thin = 0.45;
const accent = 0.1;

const wideCharacters = new Set("mwMW&");
const thinCharacters = new Set("iljtfrI .,'-!");

/**
 * This function guesses a text's width in parts of the font size. It guesses high. A sign that
 * holds several letters counts as all of them.
 */
export function guessWidth(text: string): number {
  return Array.from(text).reduce(
    (sum, character) => sum + guessCharacter(character),
    0,
  );
}

function guessCharacter(character: string): number {
  const parts = character.normalize("NFKD");
  const width = Array.from(parts).reduce(
    (sum, part) => sum + guessPart(part),
    0,
  );

  // A fullwidth i is as wide as a fullwidth W.
  return parts === character.normalize("NFD") ? width : Math.max(width, wide);
}

function guessPart(part: string): number {
  if (/\p{M}/u.test(part)) {
    return accent;
  }

  // Letters like đ, æ and ß stay whole. Past U+017F they are rare. Some hold two letters.
  if (part > "\u017F") {
    return rare;
  }

  if (part > "\u007F" || wideCharacters.has(part)) {
    return wide;
  }

  if (thinCharacters.has(part)) {
    return thin;
  }

  return part === part.toLowerCase() ? other : capital;
}

/** This function gives the font size for a text. A text too long for the width gets smaller. */
export function fitText(text: string, width: number, largest: number): number {
  const guessed = guessWidth(text);

  return guessed * largest <= width ? largest : width / guessed;
}
