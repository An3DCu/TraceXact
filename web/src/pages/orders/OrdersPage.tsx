import { Link, Navigate } from "react-router";
import { useOrders, type Order } from "../../api/orders";
import { UNREACHABLE } from "../../api/problem";
import { useSession } from "../../api/session";
import { Amounts } from "../../components/Amounts";
import { fromOrders } from "../../components/form/forms";
import { PaymentLink } from "../../components/order/PaymentLink";
import { stateWords } from "../../components/order/words";
import { usePageTitle } from "../../components/pageTitle";
import { Waiting } from "../../components/Waiting";
import { formatDate } from "../../format";
import styles from "./OrdersPage.module.css";

export function OrdersPage() {
  usePageTitle("Your orders");
  const session = useSession();
  const orders = useOrders();

  if (session === "signedOut") {
    return <Navigate to="/sign-in" state={fromOrders} replace />;
  }

  return (
    <>
      <h1>Your orders</h1>
      {session === "unreachable" ? (
        <p>{UNREACHABLE}</p>
      ) : orders.data === undefined ? (
        <Waiting error={orders.error} />
      ) : orders.data.length === 0 ? (
        <p>
          You haven&apos;t ordered yet.{" "}
          <Link to="/catalog">See the catalog</Link>
        </p>
      ) : (
        <ul className={styles.orders}>
          {orders.data.map((order) => (
            <OrderBox key={order.id} order={order} />
          ))}
        </ul>
      )}
    </>
  );
}

function OrderBox({ order }: { order: Order }) {
  return (
    <li className={styles.order}>
      <div className={styles.top}>
        <p>
          <Link to={`/orders/${order.id}`}>
            <time dateTime={order.created_at}>
              {formatDate(new Date(order.created_at))}
            </time>
          </Link>
        </p>
        <p>
          {stateWords(order)}
          {order.payment_url === null ? null : (
            <>
              {" "}
              <PaymentLink url={order.payment_url} />
            </>
          )}
        </p>
      </div>
      <Amounts
        lines={order.lines}
        deliveryCents={order.delivery_cents}
        totalCents={order.total_cents}
      />
    </li>
  );
}
