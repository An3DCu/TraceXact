import { Link, NavLink, Outlet } from "react-router";
import { useSession } from "../api/session";
import styles from "./Frame.module.css";

/**
 * The header and the footer around every page. Each page's link joins the header with its page.
 */
export function Frame() {
  const session = useSession();

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <Link to="/" className={styles.siteName}>
          TraceXact
        </Link>
        {/* The last link stays empty until the first refresh answers. */}
        <nav>
          {session === "signedIn" ? (
            <NavLink to="/account">Your account</NavLink>
          ) : null}
          {session === "signedOut" || session === "unreachable" ? (
            <NavLink to="/sign-in">Sign in</NavLink>
          ) : null}
        </nav>
      </header>
      <main className={styles.main}>
        <Outlet />
      </main>
      <footer className={styles.footer}>
        TraceXact is a made-up shop for a portfolio project. Nothing here is for
        sale.
      </footer>
    </div>
  );
}
