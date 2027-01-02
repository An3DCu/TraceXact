import type { OrderStep } from "../../api/orders";
import { formatMoment } from "../../format";
import styles from "./Timeline.module.css";
import { stepWords } from "./words";

interface TimelineProps {
  /** Only the staff's pages get names. */
  steps: (OrderStep & { by?: string | null })[];
}

/** This component lists what happened to an order. The first step comes first. */
export function Timeline({ steps }: TimelineProps) {
  return (
    <ol className={styles.timeline}>
      {steps.map((step, place) => (
        <li key={place}>
          <time dateTime={step.at} className={styles.time}>
            {formatMoment(new Date(step.at))}
          </time>
          <span>{stepWords[step.step]}</span>
          {step.by === undefined || step.by === null ? null : (
            <span className={styles.person}>{step.by}</span>
          )}
        </li>
      ))}
    </ol>
  );
}
