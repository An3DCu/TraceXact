import { useMutation } from "@tanstack/react-query";
import { Link, Navigate, useLocation } from "react-router";
import { logIn } from "../../api/account";
import { UNREACHABLE } from "../../api/problem";
import { useSession } from "../../api/session";
import { Field } from "../../components/form/Field";
import { FormLine } from "../../components/form/FormLine";
import styles from "../../components/form/Form.module.css";
import {
  afterSignIn,
  hasNewPassword,
  problemFor,
  text,
} from "../../components/form/forms";
import { usePageTitle } from "../../components/pageTitle";

export function SignInPage() {
  usePageTitle("Sign in");
  const session = useSession();
  const state: unknown = useLocation().state;
  // gcTime 0 drops the sent email and password once the page is gone.
  const signIn = useMutation({ mutationFn: logIn, gcTime: 0 });

  if (session === "signedIn") {
    return <Navigate to={afterSignIn(state)} replace />;
  }

  if (session === "loading") {
    return <p>Loading</p>;
  }

  if (session === "unreachable") {
    return (
      <>
        <h1>Sign in</h1>
        <p>{UNREACHABLE}</p>
      </>
    );
  }

  return (
    <>
      <h1>Sign in</h1>
      {hasNewPassword(state) && signIn.isIdle ? (
        <p>Your new password works now.</p>
      ) : null}
      <form
        className={styles.form}
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          const form = event.currentTarget;
          signIn.mutate({
            email: text(form, "email"),
            password: text(form, "password"),
          });
        }}
      >
        <Field
          name="email"
          label="Email"
          type="email"
          autoComplete="email"
          problem={problemFor(signIn.error, "email")}
        />
        <Field
          name="password"
          label="Password"
          type="password"
          autoComplete="current-password"
          problem={problemFor(signIn.error, "password")}
        />
        <FormLine error={signIn.error} />
        <button
          type="submit"
          className={styles.button}
          disabled={signIn.isPending}
        >
          Sign in
        </button>
      </form>
      <p>
        <Link to="/forgot-password">Forgot your password?</Link>
      </p>
      <p>
        <Link to="/register" state={state}>
          Make an account
        </Link>
      </p>
    </>
  );
}
