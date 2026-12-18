import { useState } from "react";
import { useParams } from "react-router";
import { useCatalog } from "../../api/shop";
import { usePageTitle } from "../../components/pageTitle";
import styles from "../../components/Shop.module.css";
import formStyles from "../../components/form/Form.module.css";
import { Waiting } from "../../components/Waiting";
import { firstCharacters, formatPrice, materialWords } from "../../format";
import { NotFoundText } from "../not-found/NotFoundPage";

const textLimit = 30;

/**
 * This page shows one item. It finds the item in the catalog list. The id must match exactly. Any
 * other text shows the not-found text.
 */
export function ItemPage() {
  const { id } = useParams();
  const catalog = useCatalog();
  const item = catalog.data?.find((candidate) => candidate.id === id);
  const [text, setText] = useState("");
  usePageTitle(item?.name);

  if (!catalog.isSuccess) {
    return <Waiting error={catalog.error} />;
  }

  if (item === undefined) {
    return <NotFoundText />;
  }

  return (
    <div className={styles.item}>
      <div className={styles.box} />
      <div>
        <h1>{item.name}</h1>
        <p className={styles.quiet}>
          {materialWords[item.material]}, {formatPrice(item.price_cents)}
        </p>
        <p className={styles.text}>{item.description}</p>
        <div className={`${formStyles.field ?? ""} ${styles.textBox ?? ""}`}>
          <label htmlFor="your-text">Your text</label>
          {/* No form holds the box. Enter sends nothing anywhere. */}
          <input
            id="your-text"
            type="text"
            value={text}
            aria-describedby="your-text-hint"
            onChange={(event) => {
              setText(firstCharacters(event.target.value, textLimit));
            }}
          />
          <p id="your-text-hint" className={formStyles.hint}>
            Write up to 30 characters. Ordering opens in a later version.
          </p>
        </div>
      </div>
    </div>
  );
}
