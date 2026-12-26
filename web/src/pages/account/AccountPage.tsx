import { useMutation, useQuery } from "@tanstack/react-query";
import { Link, Navigate } from "react-router";
import { fetchMe, logOut, type Role } from "../../api/account";
import { failureLine, UNREACHABLE } from "../../api/problem";
import { useSession } from "../../api/session";
import { FormLine } from "../../components/form/FormLine";
import formStyles from "../../components/form/Form.module.css";
import { usePageTitle } from "../../components/pageTitle";
import styles from "./AccountPage.module.css";

const roleWords: Record<Role, string> = {
  customer: "Customer",
  staff: "Staff",
  admin: "Admin",
};

export function AccountPage() {
  usePageTitle("Your account");
  const session = useSession();
  const me = useQuery({
    queryKey: ["account", "me"],
    queryFn: fetchMe,
    enabled: session === "signedIn",
  });
  const signOut = useMutation({ mutationFn: logOut });

  if (session === "signedOut") {
    return <Navigate to="/sign-in" replace />;
  }

  if (session === "loading") {
    return <p>Loading</p>;
  }

  if (session === "unreachable") {
    return (
      <>
        <h1>Your account</h1>
        <p>{UNREACHABLE}</p>
      </>
    );
  }

  return (
    <>
      <h1>Your account</h1>
      {me.isPending ? <p>Loading</p> : null}
      {me.isError ? <p>{failureLine(me.error)}</p> : null}
      {me.isSuccess ? (
        <dl className={styles.details}>
          <dt>Name</dt>
          <dd>{me.data.name}</dd>
          <dt>Email</dt>
          <dd>{me.data.email}</dd>
          <dt>Role</dt>
          <dd>{roleWords[me.data.role]}</dd>
        </dl>
      ) : null}
      <p>
        <Link to="/orders">Your orders</Link>
      </p>
      <FormLine error={signOut.error} />
      <button
        type="button"
        className={formStyles.button}
        disabled={signOut.isPending}
        onClick={() => {
          signOut.mutate();
        }}
      >
        Sign out
      </button>
    </>
  );
}
