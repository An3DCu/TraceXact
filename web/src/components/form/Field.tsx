import type { InputHTMLAttributes } from "react";
import styles from "./Form.module.css";

interface FieldProps {
  /** A page with two forms names each. No two fields may share an id. */
  form?: string;
  name: string;
  label: string;
  type: InputHTMLAttributes<HTMLInputElement>["type"];
  autoComplete: string;
  inputMode?: "numeric";
  /** This asks the browser to leave the text as typed. It gets no spell check. */
  isVerbatim?: boolean;
  hint?: string;
  problem?: string | undefined;
}

/**
 * This component renders one labeled field. Its hint and its problem from the API sit under it.
 */
export function Field({
  form,
  name,
  label,
  type,
  autoComplete,
  inputMode,
  isVerbatim = false,
  hint,
  problem,
}: FieldProps) {
  const id = form === undefined ? `field-${name}` : `field-${form}-${name}`;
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
        spellCheck={isVerbatim ? false : undefined}
        autoCapitalize={isVerbatim ? "none" : undefined}
        autoCorrect={isVerbatim ? "off" : undefined}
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
