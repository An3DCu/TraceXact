import { useMutation } from "@tanstack/react-query";
import { askForLink } from "../../api/account";
import { Field } from "../../components/form/Field";
import { FormLine } from "../../components/form/FormLine";
import styles from "../../components/form/Form.module.css";
import { problemFor, text } from "../../components/form/forms";
import { usePageTitle } from "../../components/pageTitle";

/** This page asks for a link by mail. It never says whether the shop knows the email. */
export function ForgotPasswordPage() {
  usePageTitle("Forgot your password?");
  const ask = useMutation({ mutationFn: askForLink });

  return (
    <>
      <h1>Forgot your password?</h1>
      {/* A screen reader reads a new line in this box out. The box has to be here first. */}
      <div role="status">
        {ask.isSuccess ? (
          <p>If we know that email you get a link in a few minutes.</p>
        ) : null}
      </div>
      {ask.isSuccess ? null : (
        <form
          className={styles.form}
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            ask.mutate(text(event.currentTarget, "email"));
          }}
        >
          <Field
            name="email"
            label="Email"
            type="email"
            autoComplete="email"
            problem={problemFor(ask.error, "email")}
          />
          <FormLine error={ask.error} />
          <button
            type="submit"
            className={styles.button}
            disabled={ask.isPending}
          >
            Send me a link
          </button>
        </form>
      )}
    </>
  );
}
