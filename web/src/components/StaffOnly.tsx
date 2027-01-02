import type { ReactNode } from "react";
import { Navigate, useLocation } from "react-router";
import { useMe } from "../api/me";
import { UNREACHABLE } from "../api/problem";
import { useSession } from "../api/session";
import { NotFoundPage } from "../pages/not-found/NotFoundPage";
import { fromPage } from "./form/forms";
import { Waiting } from "./Waiting";

/**
 * This component shows a page to the staff and the admin only. onlyAdmin keeps the staff out too.
 * Any other account sees the not-found text. A visitor signs in first. The API checks the role again
 * on every request.
 */
export function StaffOnly({
  onlyAdmin = false,
  children,
}: {
  onlyAdmin?: boolean;
  children: ReactNode;
}) {
  const session = useSession();
  const { pathname, search } = useLocation();
  const me = useMe();

  if (session === "signedOut") {
    return (
      <Navigate to="/sign-in" state={fromPage(pathname + search)} replace />
    );
  }

  if (session === "unreachable") {
    return <p>{UNREACHABLE}</p>;
  }

  if (me.data === undefined) {
    return <Waiting error={me.error} />;
  }

  const { role } = me.data;
  const mayEnter = role === "admin" || (role === "staff" && !onlyAdmin);

  return mayEnter ? children : <NotFoundPage />;
}
