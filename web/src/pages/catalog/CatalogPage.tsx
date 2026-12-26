import { Link } from "react-router";
import { useCatalog } from "../../api/shop";
import { usePageTitle } from "../../components/pageTitle";
import { Preview } from "../../components/Preview";
import styles from "../../components/Shop.module.css";
import { Waiting } from "../../components/Waiting";
import { formatPrice, materialWords } from "../../format";

export function CatalogPage() {
  usePageTitle("Catalog");
  const catalog = useCatalog();

  return (
    <>
      <h1>Catalog</h1>
      <p>
        The shop makes nine pieces in wood, glass and metal. Each takes one line
        of text of up to 30 characters.
      </p>
      {catalog.isSuccess ? (
        <ul className={styles.grid}>
          {catalog.data.map((item) => (
            <li key={item.id}>
              <Link to={`/catalog/${item.id}`} className={styles.card}>
                <div className={styles.box}>
                  <Preview itemId={item.id} />
                </div>
                <p className={styles.name}>{item.name}</p>
                <p className={`${styles.name ?? ""} ${styles.quiet ?? ""}`}>
                  {materialWords[item.material]},{" "}
                  {formatPrice(item.price_cents)}
                </p>
              </Link>
            </li>
          ))}
        </ul>
      ) : (
        <Waiting error={catalog.error} />
      )}
    </>
  );
}
