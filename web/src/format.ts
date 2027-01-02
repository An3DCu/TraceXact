import type { Material } from "./api/shop";

export const materialWords: Record<Material, string> = {
  wood: "Wood",
  glass: "Glass",
  metal: "Metal",
};

/**
 * This function reads whole cents as euros. 1200 reads "12.00 EUR". 100000 reads "1,000.00 EUR".
 * Only whole numbers are used.
 */
export function formatPrice(cents: number): string {
  const euros = Math.floor(cents / 100);
  const rest = cents % 100;
  const grouped = String(euros).replace(/\B(?=(\d{3})+(?!\d))/g, ",");

  return `${grouped}.${String(rest).padStart(2, "0")} EUR`;
}

const dayMonthYear = new Intl.DateTimeFormat("en-GB", {
  day: "numeric",
  month: "long",
  year: "numeric",
});

/** This function writes a moment as "1 January 2030". It uses the visitor's own time zone. */
export function formatDate(moment: Date): string {
  return dayMonthYear.format(moment);
}

const dayAndTime = new Intl.DateTimeFormat("en-GB", {
  day: "numeric",
  month: "long",
  year: "numeric",
  hour: "2-digit",
  minute: "2-digit",
  hourCycle: "h23",
});

/** This function writes a moment as "1 January 2030, 09:05" in the visitor's own time zone. */
export function formatMoment(moment: Date): string {
  const parts = new Map(
    dayAndTime.formatToParts(moment).map((part) => [part.type, part.value]),
  );
  const read = (type: Intl.DateTimeFormatPartTypes) => parts.get(type) ?? "";

  return `${read("day")} ${read("month")} ${read("year")}, ${read("hour")}:${read("minute")}`;
}

/** This function keeps the first characters of a text. An emoji counts as one character. */
export function firstCharacters(text: string, count: number): string {
  return Array.from(text).slice(0, count).join("");
}
