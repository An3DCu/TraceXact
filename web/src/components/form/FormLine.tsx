import { failureLine } from "../../api/problem";
import styles from "./Form.module.css";

/** This component is the form's own line above its button. It shows only after a failure. */
export function FormLine({ error }: { error: unknown }) {
  if (error === null || error === undefined) {
    return null;
  }

  return (
    <p className={styles.formLine} role="alert">
      {failureLine(error)}
    </p>
  );
}
