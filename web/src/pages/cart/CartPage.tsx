import { Link, useLocation } from "react-router";
import {
  useCart,
  useGuestLinesWait,
  useRemoveLine,
  useSetQuantity,
  type CartLine,
} from "../../api/cart";
import { useSession } from "../../api/session";
import { FormLine } from "../../components/form/FormLine";
import formStyles from "../../components/form/Form.module.css";
import { fromCart, wasDeclined } from "../../components/form/forms";
import { QuantityList } from "../../components/form/QuantityList";
import { usePageTitle } from "../../components/pageTitle";
import { Waiting } from "../../components/Waiting";
import { formatPrice } from "../../format";
import styles from "./CartPage.module.css";

export function CartPage() {
  usePageTitle("Your cart");
  const session = useSession();
  const isDeclined = wasDeclined(useLocation().state);
  const { cart, error } = useCart();
  const guestLinesWait = useGuestLinesWait();
  const setQuantity = useSetQuantity();
  const remove = useRemoveLine();

  if (cart === null) {
    return (
      <>
        <h1>Your cart</h1>
        <Waiting error={error} />
      </>
    );
  }

  if (cart.lines.length === 0) {
    return (
      <>
        <h1>Your cart</h1>
        <p>
          Your cart is empty. <Link to="/catalog">See the catalog</Link>
        </p>
      </>
    );
  }

  return (
    <>
      <h1>Your cart</h1>
      {isDeclined ? (
        <p>The payment was declined. Your cart is still here.</p>
      ) : null}
      {guestLinesWait ? (
        <p>
          The lines you picked before you signed in don&apos;t fit in your cart
          yet. Remove some lines to make room.
        </p>
      ) : null}
      <div className={styles.cart}>
        <ul className={styles.lines}>
          {cart.lines.map((line) => (
            <Line
              key={line.id}
              line={line}
              removing={remove.isPending}
              onQuantity={(quantity) => {
                remove.reset();
                setQuantity.mutate({ line, quantity });
              }}
              onRemove={() => {
                setQuantity.reset();
                remove.mutate(line);
              }}
            />
          ))}
        </ul>
        <dl className={styles.amounts}>
          <dt>Delivery</dt>
          <dd>{formatPrice(cart.delivery_cents)}</dd>
          <dt>Total</dt>
          <dd>{formatPrice(cart.total_cents)}</dd>
        </dl>
      </div>
      <FormLine error={setQuantity.error ?? remove.error} />
      {session === "signedIn" ? (
        <Link to="/checkout" className={formStyles.button}>
          Continue to delivery
        </Link>
      ) : (
        <p>
          <Link to="/sign-in" state={fromCart}>
            Sign in
          </Link>{" "}
          or{" "}
          <Link to="/register" state={fromCart}>
            register
          </Link>{" "}
          to check out. Your cart comes with you.
        </p>
      )}
    </>
  );
}

function Line({
  line,
  removing,
  onQuantity,
  onRemove,
}: {
  line: CartLine;
  removing: boolean;
  onQuantity: (quantity: number) => void;
  onRemove: () => void;
}) {
  const nameId = `line-${line.id}`;
  const removeId = `remove-${line.id}`;

  return (
    <li className={styles.line}>
      <div id={nameId} className={styles.name}>
        <p>{line.item.name}</p>
        <p className={styles.quiet}>{line.text}</p>
      </div>
      <QuantityList
        id={`quantity-${line.id}`}
        label="Quantity"
        describedBy={nameId}
        value={line.quantity}
        onChange={onQuantity}
      />
      <div className={styles.price}>
        <p>{formatPrice(line.item.price_cents * line.quantity)}</p>
        {line.quantity === 1 ? null : (
          <p className={styles.each}>
            {formatPrice(line.item.price_cents)} each
          </p>
        )}
      </div>
      <button
        type="button"
        id={removeId}
        className={styles.remove}
        aria-describedby={nameId}
        disabled={removing}
        onClick={onRemove}
      >
        Remove
      </button>
    </li>
  );
}
