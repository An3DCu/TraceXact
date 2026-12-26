import { Link, Navigate } from "react-router";
import { useOrders, type Order } from "../../api/orders";
import { pathHere } from "../../api/payments";
import { UNREACHABLE } from "../../api/problem";
import { useSession } from "../../api/session";
import { Amounts } from "../../components/Amounts";
import { fromOrders } from "../../components/form/forms";
import { usePageTitle } from "../../components/pageTitle";
import { Waiting } from "../../components/Waiting";
import { formatDate } from "../../format";
import styles from "./OrdersPage.module.css";

const statusWords: Record<Order["status"], string> = {
  pending: "Waiting for payment",
  paid: "Paid",
  failed: "Payment declined",
  expired: "Payment timed out",
};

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

function PaymentLink({ url }: { url: string }) {
  const path = pathHere(url);

  return path === null ? (
    <a href={url}>Go to payment</a>
  ) : (
    <Link to={path}>Go to payment</Link>
  );
}

function OrderBox({ order }: { order: Order }) {
  return (
    <li className={styles.order}>
      <div className={styles.top}>
        <p>
          <time dateTime={order.created_at}>
            {formatDate(new Date(order.created_at))}
          </time>
        </p>
        <p>
          {statusWords[order.status]}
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
