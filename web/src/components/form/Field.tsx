import type { InputHTMLAttributes } from "react";
import styles from "./Form.module.css";

interface FieldProps {
  name: string;
  label: string;
  type: InputHTMLAttributes<HTMLInputElement>["type"];
  autoComplete: string;
  inputMode?: "numeric";
  hint?: string;
  problem?: string | undefined;
}

/**
 * This component renders one labeled field. Its hint and its problem from the API sit under it.
 */
export function Field({
  name,
  label,
  type,
  autoComplete,
  inputMode,
  hint,
  problem,
}: FieldProps) {
  const id = `field-${name}`;
  const hintId = `${id}-hint`;
  const problemId = `${id}-problem`;
  const describedBy = [
    hint === undefined ? null : hintId,
    problem === undefined ? null : problemId,
  ]
    .filter((part) => part !== null)
    .join(" ");

  return (
    <div className={styles.field}>
      <label htmlFor={id}>{label}</label>
      <input
        id={id}
        name={name}
        type={type}
        autoComplete={autoComplete}
        inputMode={inputMode}
        aria-invalid={problem === undefined ? undefined : true}
        aria-describedby={describedBy === "" ? undefined : describedBy}
      />
      {hint === undefined ? null : (
        <p id={hintId} className={styles.hint}>
          {hint}
        </p>
      )}
      {problem === undefined ? null : (
        <p id={problemId} className={styles.problem}>
          {problem}
        </p>
      )}
    </div>
  );
}
