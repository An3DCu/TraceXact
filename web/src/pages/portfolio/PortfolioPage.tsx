import { usePortfolio } from "../../api/shop";
import { usePageTitle } from "../../components/pageTitle";
import styles from "../../components/Shop.module.css";
import { Waiting } from "../../components/Waiting";

export function PortfolioPage() {
  usePageTitle("Portfolio");
  const portfolio = usePortfolio();

  return (
    <>
      <h1>Portfolio</h1>
      <p>This is work from the bench. The pictures come in a later version.</p>
      {!portfolio.isSuccess ? (
        <Waiting error={portfolio.error} />
      ) : portfolio.data.length === 0 ? (
        <p>There are no pieces yet.</p>
      ) : (
        <ul className={`${styles.grid ?? ""} ${styles.pairs ?? ""}`}>
          {portfolio.data.map((piece) => (
            <li key={piece.id} className={styles.card}>
              <div className={styles.box} />
              <p className={styles.name}>{piece.title}</p>
              <p className={`${styles.text ?? ""} ${styles.quiet ?? ""}`}>
                {piece.description}
              </p>
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
