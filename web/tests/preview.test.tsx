import { render } from "@testing-library/react";
import { expect, test } from "vitest";
import { fitText, guessWidth } from "../src/components/fitText";
import { Preview } from "../src/components/Preview";
import { seed } from "./repoFiles";

// Each row of the seed holds an id as hex, a position, a name and a material.
const items = Array.from(
  seed.matchAll(/\(X'([0-9a-f]{32})', \d, '([^']+)', '(wood|glass|metal)'/g),
  ([, hex = "", name = "", material = ""]) => ({
    id: hex.replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, "$1-$2-$3-$4-$5"),
    name,
    material,
  }),
);

test("the seed holds nine items", () => {
  expect(items).toHaveLength(9);
});

test.each(items)("$name has its own shape in $material", (item) => {
  const { container } = render(<Preview itemId={item.id} text="Happy 30" />);
  const drawing = container.querySelector("svg");

  expect(drawing?.getAttribute("class")).toMatch(new RegExp(item.material));
  expect(drawing?.getAttribute("aria-hidden")).toBe("true");
  expect(container.querySelector("text")?.textContent).toBe("Happy 30");
});

test("no two items share a drawing", () => {
  const drawings = items.map(({ id }) => {
    const { container } = render(<Preview itemId={id} />);

    return container.innerHTML;
  });

  expect(new Set(drawings).size).toBe(9);
});

test("an item without a shape draws nothing", () => {
  const { container } = render(
    <Preview itemId="01a27b6f-ed01-7e3b-b15b-000000000000" text="Happy 30" />,
  );

  expect(container.innerHTML).toBe("");
});

test("a short text keeps the largest size and a long one gets smaller", () => {
  // Two lowercase letters are 2 * 0.65 = 1.3 of the size. At 14 that's 18.2.
  expect(guessWidth("ab")).toBeCloseTo(1.3);
  expect(fitText("ab", 66, 14)).toBe(14);
  // 30 of W are 30 of the size. A width of 66 leaves 66 / 30 = 2.2.
  expect(fitText("W".repeat(30), 66, 14)).toBeCloseTo(2.2);
  expect(fitText("", 66, 14)).toBe(14);
});

test("an accent widens a letter a little", () => {
  // In \u0165 the accent stands beside the t.
  expect(guessWidth("\u0165")).toBeCloseTo(guessWidth("t") + 0.1);
  expect(guessWidth("\u017D")).toBeCloseTo(guessWidth("Z") + 0.1);
});

test("a 1 is as wide as the other digits", () => {
  expect(guessWidth("1")).toBe(guessWidth("8"));
});

test("a sign that holds several letters counts as all of them", () => {
  // \u01C4 is D and Z with an accent. That's 2 * 0.8 + 0.1 = 1.7.
  expect(guessWidth("\u01C4")).toBeCloseTo(1.7);
  // A fullwidth i takes the full size.
  expect(guessWidth("\uFF49")).toBe(1);
  // \u00E6 is one letter. \u0238 is a rare one that holds two.
  expect(guessWidth("\u00E6")).toBe(1);
  expect(guessWidth("\u0238")).toBe(1.5);
});
