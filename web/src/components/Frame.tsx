import { Link, Outlet } from "react-router";
import styles from "./Frame.module.css";

/**
 * The header and the footer around every page. Each page's link joins the header with its page.
 */
export function Frame() {
  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <Link to="/" className={styles.siteName}>
          TraceXact
        </Link>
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
