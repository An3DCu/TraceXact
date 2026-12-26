import { formatPrice } from "../format";
import styles from "./Amounts.module.css";

interface AmountsProps {
  lines: {
    name: string;
    text: string;
    quantity: number;
    price_cents: number;
  }[];
  deliveryCents: number;
  totalCents: number;
}

/** This component lists an order's lines with their prices. The fee and the total follow. */
export function Amounts({ lines, deliveryCents, totalCents }: AmountsProps) {
  return (
    <dl className={styles.amounts}>
      {lines.map((line, place) => (
        <Amount
          key={place}
          what={`${line.name} "${line.text}" x${String(line.quantity)}`}
          cents={line.price_cents * line.quantity}
        />
      ))}
      <Amount what="Delivery" cents={deliveryCents} />
      <Amount what="Total" cents={totalCents} />
    </dl>
  );
}

function Amount({ what, cents }: { what: string; cents: number }) {
  return (
    <>
      <dt>{what}</dt>
      <dd>{formatPrice(cents)}</dd>
    </>
  );
}
