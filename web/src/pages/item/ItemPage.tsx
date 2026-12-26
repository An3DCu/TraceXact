import { useState } from "react";
import { Link, useParams } from "react-router";
import { useAddLine } from "../../api/cart";
import { textLimit } from "../../api/engraving";
import { useSession } from "../../api/session";
import { useCatalog } from "../../api/shop";
import { FormLine } from "../../components/form/FormLine";
import formStyles from "../../components/form/Form.module.css";
import { problemFor } from "../../components/form/forms";
import { QuantityList } from "../../components/form/QuantityList";
import { usePageTitle } from "../../components/pageTitle";
import { Preview } from "../../components/Preview";
import styles from "../../components/Shop.module.css";
import { Waiting } from "../../components/Waiting";
import { firstCharacters, formatPrice, materialWords } from "../../format";
import { NotFoundText } from "../not-found/NotFoundPage";

/**
 * This page shows one item. It finds the item in the catalog list. The id must match exactly. Any
 * other text shows the not-found text.
 */
export function ItemPage() {
  const { id } = useParams();
  const catalog = useCatalog();
  const session = useSession();
  const item = catalog.data?.find((candidate) => candidate.id === id);
  const [text, setText] = useState("");
  const [quantity, setQuantity] = useState(1);
  const add = useAddLine();
  usePageTitle(item?.name);

  if (!catalog.isSuccess) {
    return <Waiting error={catalog.error} />;
  }

  if (item === undefined) {
    return <NotFoundText />;
  }

  const problem = problemFor(add.error, "text");
  const quantityProblem = problemFor(add.error, "quantity");

  return (
    <div className={styles.item}>
      <div className={styles.box}>
        <Preview itemId={item.id} text={text} />
      </div>
      <div>
        <h1>{item.name}</h1>
        <p className={styles.quiet}>
          {materialWords[item.material]}, {formatPrice(item.price_cents)}
        </p>
        <p className={styles.text}>{item.description}</p>
        <form
          className={formStyles.form}
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            add.mutate({ item_id: item.id, text, quantity });
          }}
        >
          <div className={formStyles.field}>
            <label htmlFor="your-text">Your text</label>
            <input
              id="your-text"
              type="text"
              value={text}
              autoComplete="off"
              aria-invalid={problem === undefined ? undefined : true}
              aria-describedby={
                problem === undefined
                  ? "your-text-hint"
                  : "your-text-hint your-text-problem"
              }
              onChange={(event) => {
                add.reset();
                // A letter typed in two parts counts as one.
                const typed = event.target.value.normalize("NFC");
                setText(firstCharacters(typed, textLimit));
              }}
            />
            <p id="your-text-hint" className={formStyles.hint}>
              Write up to 30 characters.
            </p>
            {problem === undefined ? null : (
              <p
                id="your-text-problem"
                className={formStyles.problem}
                role="alert"
              >
                {problem}
              </p>
            )}
          </div>
          <div className={formStyles.field}>
            <label htmlFor="quantity">Quantity</label>
            <QuantityList
              id="quantity"
              describedBy={
                quantityProblem === undefined ? undefined : "quantity-problem"
              }
              value={quantity}
              onChange={(next) => {
                add.reset();
                setQuantity(next);
              }}
            />
            {quantityProblem === undefined ? null : (
              <p
                id="quantity-problem"
                className={formStyles.problem}
                role="alert"
              >
                {quantityProblem}
              </p>
            )}
          </div>
          <FormLine
            error={
              (problem ?? quantityProblem) === undefined ? add.error : null
            }
          />
          {/* The cart is the account's or the guest's. The first refresh decides which. */}
          <button
            type="submit"
            className={formStyles.button}
            disabled={session === "loading" || add.isPending}
          >
            Add to cart
          </button>
          <p className={styles.added} role="status">
            {add.isSuccess ? (
              <>
                Added to your cart. <Link to="/cart">See your cart</Link>
              </>
            ) : null}
          </p>
        </form>
      </div>
    </div>
  );
}
