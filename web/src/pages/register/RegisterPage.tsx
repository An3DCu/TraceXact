import { useMutation } from "@tanstack/react-query";
import { Link, Navigate, useLocation } from "react-router";
import { register } from "../../api/account";
import { UNREACHABLE } from "../../api/problem";
import { useSession } from "../../api/session";
import { Field } from "../../components/form/Field";
import { FormLine } from "../../components/form/FormLine";
import styles from "../../components/form/Form.module.css";
import {
  afterSignIn,
  problemFor,
  takenLine,
  text,
} from "../../components/form/forms";
import { usePageTitle } from "../../components/pageTitle";

export function RegisterPage() {
  usePageTitle("Register");
  const session = useSession();
  const state: unknown = useLocation().state;
  // gcTime 0 drops the sent fields once the page is gone.
  const signUp = useMutation({ mutationFn: register, gcTime: 0 });

  if (session === "signedIn") {
    return <Navigate to={afterSignIn(state)} replace />;
  }

  if (session === "loading") {
    return <p>Loading</p>;
  }

  if (session === "unreachable") {
    return (
      <>
        <h1>Register</h1>
        <p>{UNREACHABLE}</p>
      </>
    );
  }

  const error = signUp.error;
  const taken = takenLine(error);

  return (
    <>
      <h1>Register</h1>
      <form
        className={styles.form}
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          const form = event.currentTarget;
          signUp.mutate({
            email: text(form, "email"),
            password: text(form, "password"),
            name: text(form, "name"),
          });
        }}
      >
        <Field
          name="email"
          label="Email"
          type="email"
          autoComplete="email"
          problem={taken ?? problemFor(error, "email")}
        />
        <Field
          name="password"
          label="Password"
          type="password"
          autoComplete="new-password"
          hint="Use at least 8 characters."
          problem={problemFor(error, "password")}
        />
        <Field
          name="name"
          label="Name"
          type="text"
          autoComplete="name"
          problem={problemFor(error, "name")}
        />
        <FormLine error={taken === undefined ? error : null} />
        <button
          type="submit"
          className={styles.button}
          disabled={signUp.isPending}
        >
          Register
        </button>
      </form>
      <p>
        <Link to="/sign-in" state={state}>
          Sign in instead
        </Link>
      </p>
    </>
  );
}
