import { Link, NavLink, Outlet } from "react-router";
import { useCartCount, useGuestCartMove } from "../api/cart";
import { useMe } from "../api/me";
import { useSession } from "../api/session";
import styles from "./Frame.module.css";

/**
 * This component renders the header and the footer around every page. Catalog stays current on
 * an item page. The staff and the admin get a second bar. Only the admin's bar links to
 * People.
 */
export function Frame() {
  const session = useSession();
  const count = useCartCount();
  useGuestCartMove();
  const role = useMe().data?.role;
  const isStaff = role === "staff" || role === "admin";

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <Link to="/" className={styles.siteName}>
          TraceXact
        </Link>
        <nav className={styles.links}>
          <NavLink to="/catalog">Catalog</NavLink>
          <NavLink to="/portfolio">Portfolio</NavLink>
          <NavLink to="/team">Team</NavLink>
          <NavLink to="/about">About</NavLink>
          <NavLink to="/cart">
            {count === 0 ? "Cart" : `Cart (${String(count)})`}
          </NavLink>
          {/* The last link stays empty until the first refresh answers. */}
          {session === "signedIn" ? (
            <NavLink to="/account">Your account</NavLink>
          ) : null}
          {session === "signedOut" || session === "unreachable" ? (
            <NavLink to="/sign-in">Sign in</NavLink>
          ) : null}
        </nav>
      </header>
      {isStaff ? (
        <nav aria-label="Staff" className={styles.staff}>
          <span>Staff</span>
          <NavLink to="/staff/orders">Orders</NavLink>
          {role === "admin" ? (
            <NavLink to="/staff/people">People</NavLink>
          ) : null}
        </nav>
      ) : null}
      <main className={styles.main}>
        <Outlet />
      </main>
      <footer className={styles.footer}>
        TraceXact is a made-up shop for a portfolio project. Its checkout takes
        no money.
      </footer>
    </div>
  );
}
