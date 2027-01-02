import { useMutation } from "@tanstack/react-query";
import { Link, useLocation, useNavigate } from "react-router";
import { setNewPassword } from "../../api/account";
import { ApiError } from "../../api/problem";
import { signedOut } from "../../api/session";
import { Field } from "../../components/form/Field";
import { FormLine } from "../../components/form/FormLine";
import styles from "../../components/form/Form.module.css";
import { fromReset, problemFor, text } from "../../components/form/forms";
import { usePageTitle } from "../../components/pageTitle";

/** The mail's link leads here. The token stands behind the #. The browser leaves that
 * part out of the page's request. */
export function ResetPasswordPage() {
  usePageTitle("Set a new password");
  const token = useLocation().hash.slice(1);

  // Another link in the same tab only changes the part behind the #. The new key then gives a
  // fresh form.
  return <NewPassword key={token} token={token} />;
}

function NewPassword({ token }: { token: string }) {
  const navigate = useNavigate();
  // gcTime 0 drops the sent password once the page is gone.
  const set = useMutation({ mutationFn: setNewPassword, gcTime: 0 });
  const isDead = token === "" || isDeadLink(set.error);

  return (
    <>
      <h1>Set a new password</h1>
      {isDead ? (
        <p role="alert">
          This link doesn&apos;t work any more.{" "}
          <Link to="/forgot-password">Ask for a new one</Link>
        </p>
      ) : (
        <form
          className={styles.form}
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            set.mutate(
              { token, password: text(event.currentTarget, "password") },
              {
                onSuccess: () => {
                  // The API cleared this browser's cookies. Every tab signs out.
                  signedOut();
                  void navigate("/sign-in", {
                    replace: true,
                    state: fromReset,
                  });
                },
              },
            );
          }}
        >
          <Field
            name="password"
            label="New password"
            type="password"
            autoComplete="new-password"
            hint="Use at least 8 characters."
            problem={problemFor(set.error, "password")}
          />
          <FormLine error={set.error} />
          <button
            type="submit"
            className={styles.button}
            disabled={set.isPending}
          >
            Set the password
          </button>
        </form>
      )}
    </>
  );
}

/** A 400 without a field's problem is about the link. */
function isDeadLink(error: unknown): boolean {
  return (
    error instanceof ApiError &&
    error.status === 400 &&
    error.problems.length === 0
  );
}
