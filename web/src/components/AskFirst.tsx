import { useId, useState } from "react";
import styles from "./AskFirst.module.css";
import formStyles from "./form/Form.module.css";

interface AskFirstProps {
  label: string;
  /** This is the id of the text a screen reader reads after the label. */
  describedBy?: string;
  question: string;
  isLight?: boolean;
  /** The question gets this class too. */
  className?: string | undefined;
  isPending: boolean;
  onAsk?: () => void;
  /** It gets a function that puts the button back. */
  onYes: (close: () => void) => void;
}

/** This component is a button that asks once before it does anything. */
export function AskFirst({
  label,
  describedBy,
  question,
  isLight = false,
  className = "",
  isPending,
  onAsk,
  onYes,
}: AskFirstProps) {
  const [isAsking, setAsking] = useState(false);
  const questionId = useId();

  if (!isAsking) {
    return (
      <button
        type="button"
        className={isLight ? styles.light : formStyles.button}
        aria-describedby={describedBy}
        disabled={isPending}
        onClick={() => {
          onAsk?.();
          setAsking(true);
        }}
      >
        {label}
      </button>
    );
  }

  return (
    <div
      role="group"
      aria-labelledby={questionId}
      className={`${styles.question ?? ""} ${className}`}
    >
      <p id={questionId}>{question}</p>
      <div className={styles.buttons}>
        <button
          type="button"
          className={formStyles.button}
          disabled={isPending}
          onClick={() => {
            onYes(() => {
              setAsking(false);
            });
          }}
        >
          Yes
        </button>
        {/* The keyboard lands here. A held Enter key then presses No. */}
        <button
          type="button"
          className={styles.light}
          autoFocus
          disabled={isPending}
          onClick={() => {
            setAsking(false);
          }}
        >
          No
        </button>
      </div>
    </div>
  );
}
