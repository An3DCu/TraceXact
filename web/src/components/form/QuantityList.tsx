import { mostPerLine } from "../../api/guestCart";
import styles from "./QuantityList.module.css";

interface QuantityListProps {
  id: string;
  value: number;
  label?: string;
  describedBy?: string;
  onChange: (quantity: number) => void;
}

/** This component renders the list from 1 to 10 a customer picks a quantity from. */
export function QuantityList({
  id,
  value,
  label,
  describedBy,
  onChange,
}: QuantityListProps) {
  return (
    <select
      id={id}
      className={styles.list}
      value={value}
      aria-label={label}
      aria-describedby={describedBy}
      onChange={(event) => {
        onChange(Number(event.target.value));
      }}
    >
      {Array.from({ length: mostPerLine }, (_, index) => (
        <option key={index} value={index + 1}>
          {index + 1}
        </option>
      ))}
    </select>
  );
}
