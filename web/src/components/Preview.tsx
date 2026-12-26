import type { ReactNode } from "react";
import { cleanText } from "../api/engraving";
import { fitText } from "./fitText";
import styles from "./Preview.module.css";

interface Shape {
  /** It's the drawing's width and height. */
  size: [number, number];
  tint: "wood" | "glass" | "metal";
  drawing: ReactNode;
  /** It's the middle of the line the laser draws and the room it has. */
  line: { x: number; y: number; width: number };
}

const largestText = 14;

// The catalog's nine ids are fixed in its migration. The admin can rename an item.
const shapes: Record<string, Shape> = {
  // The coaster is round.
  "01a27b6f-ed01-7e3b-b15b-842ca7b32ff6": {
    size: [92, 92],
    tint: "wood",
    drawing: <circle cx="46" cy="46" r="38" />,
    line: { x: 46, y: 46, width: 66 },
  },
  // The cutting board has a hole to hang it by.
  "01a27b6f-ed03-71bf-b6a3-e7a9b29880d0": {
    size: [196, 112],
    tint: "wood",
    drawing: (
      <>
        <rect x="8" y="8" width="180" height="96" rx="10" />
        <rect
          className={styles.hole}
          x="164"
          y="46"
          width="16"
          height="20"
          rx="8"
        />
      </>
    ),
    line: { x: 88, y: 56, width: 136 },
  },
  // The door sign has two screw holes.
  "01a27b6f-ed05-7d54-896e-21cf4715ded9": {
    size: [196, 86],
    tint: "wood",
    drawing: (
      <>
        <rect x="8" y="8" width="180" height="70" rx="4" />
        <circle className={styles.hole} cx="20" cy="20" r="3" />
        <circle className={styles.hole} cx="176" cy="20" r="3" />
      </>
    ),
    line: { x: 98, y: 43, width: 160 },
  },
  // The tumbler gets narrower toward its foot.
  "01a27b6f-ed07-7969-a067-50e1378f4929": {
    size: [80, 94],
    tint: "glass",
    drawing: <path d="M8 8 L72 8 L64 86 L16 86 Z" />,
    line: { x: 40, y: 47, width: 48 },
  },
  // The wine glass has a bowl, a stem and a foot.
  "01a27b6f-ed09-7549-befb-5741367a41f6": {
    size: [96, 108],
    tint: "glass",
    drawing: (
      <>
        <path d="M8 8 L88 8 L78 58 Q48 80 18 58 Z" />
        <line x1="48" y1="69" x2="48" y2="98" />
        <line x1="24" y1="98" x2="72" y2="98" />
      </>
    ),
    line: { x: 48, y: 34, width: 62 },
  },
  // The award is a block of glass on a base.
  "01a27b6f-ed0b-784e-8e15-cfac8e70aa96": {
    size: [112, 116],
    tint: "glass",
    drawing: (
      <>
        <path d="M16 8 L96 8 L84 92 L28 92 Z" />
        <rect x="8" y="94" width="96" height="14" rx="2" />
      </>
    ),
    line: { x: 56, y: 50, width: 60 },
  },
  // The keyring has a hole for the ring.
  "01a27b6f-ed0e-77bb-aa87-d47f5ade21cd": {
    size: [136, 86],
    tint: "metal",
    drawing: (
      <>
        <rect x="8" y="8" width="120" height="70" rx="14" />
        <circle className={styles.hole} cx="26" cy="26" r="6" />
      </>
    ),
    line: { x: 68, y: 46, width: 104 },
  },
  // The plaque has a screw in each corner.
  "01a27b6f-ed10-7399-ba7d-340329c2d7a1": {
    size: [176, 106],
    tint: "metal",
    drawing: (
      <>
        <rect x="8" y="8" width="160" height="90" rx="4" />
        <circle className={styles.hole} cx="20" cy="20" r="3" />
        <circle className={styles.hole} cx="156" cy="20" r="3" />
        <circle className={styles.hole} cx="20" cy="86" r="3" />
        <circle className={styles.hole} cx="156" cy="86" r="3" />
      </>
    ),
    line: { x: 88, y: 53, width: 142 },
  },
  // The business card is a small metal card.
  "01a27b6f-ed12-7053-9cb1-277285a81662": {
    size: [156, 96],
    tint: "metal",
    drawing: <rect x="8" y="8" width="140" height="80" rx="6" />,
    line: { x: 78, y: 48, width: 124 },
  },
};

/**
 * This component draws an item in its own shape with the customer's text on it. Screen readers skip
 * the drawing. An item without a shape draws nothing.
 */
export function Preview({
  itemId,
  text = "",
}: {
  itemId: string;
  text?: string;
}) {
  const shape = shapes[itemId];

  if (shape === undefined) {
    return null;
  }

  const line = cleanText(text);
  const [width, height] = shape.size;

  return (
    <svg
      className={`${styles.preview ?? ""} ${styles[shape.tint] ?? ""}`}
      viewBox={`0 0 ${String(width)} ${String(height)}`}
      aria-hidden="true"
    >
      {shape.drawing}
      <text
        x={shape.line.x}
        y={shape.line.y}
        fontSize={fitText(line, shape.line.width, largestText)}
      >
        {line}
      </text>
    </svg>
  );
}
