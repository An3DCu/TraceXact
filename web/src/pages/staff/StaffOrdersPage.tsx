import { Link, useSearchParams } from "react-router";
import { useStaffOrders, type StaffOrder } from "../../api/staff";
import { FormLine } from "../../components/form/FormLine";
import { stateWords } from "../../components/order/words";
import { usePageTitle } from "../../components/pageTitle";
import { StaffOnly } from "../../components/StaffOnly";
import { Waiting } from "../../components/Waiting";
import { formatDate, formatPrice } from "../../format";
import styles from "./StaffOrdersPage.module.css";

export function StaffOrdersPage() {
  return (
    <StaffOnly>
      <Orders />
    </StaffOnly>
  );
}

function Orders() {
  usePageTitle("Orders");
  const [query] = useSearchParams();
  const show = query.get("show") === "all" ? "all" : "to_do";
  const orders = useStaffOrders(show);
  const items = orders.data?.pages.flatMap((page) => page.items);

  return (
    <>
      <h1>Orders</h1>
      <nav aria-label="Lists" className={styles.lists}>
        <Link
          to="/staff/orders"
          aria-current={show === "to_do" ? "page" : undefined}
        >
          To do
        </Link>
        <Link
          to="/staff/orders?show=all"
          aria-current={show === "all" ? "page" : undefined}
        >
          All
        </Link>
      </nav>
      {items === undefined ? (
        <Waiting error={orders.error} />
      ) : (
        <FormLine error={orders.error} />
      )}
      {items?.length === 0 && orders.error === null ? (
        <p>{show === "all" ? "There are no orders yet." : "Nothing to do."}</p>
      ) : null}
      {items === undefined || items.length === 0 ? null : (
        <>
          <ul className={styles.orders}>
            {items.map((order) => (
              <OrderRow key={order.id} order={order} />
            ))}
          </ul>
          {orders.hasNextPage ? (
            <button
              type="button"
              className={styles.more}
              disabled={orders.isFetchingNextPage}
              onClick={() => {
                void orders.fetchNextPage();
              }}
            >
              {show === "all" ? "Older orders" : "More orders"}
            </button>
          ) : null}
        </>
      )}
    </>
  );
}

function OrderRow({ order }: { order: StaffOrder }) {
  return (
    <li className={styles.order}>
      <p>
        <Link to={`/staff/orders/${order.id}`}>
          <time dateTime={order.created_at}>
            {formatDate(new Date(order.created_at))}
          </time>
        </Link>
      </p>
      <p className={styles.right}>{stateWords(order)}</p>
      <p className={styles.quiet}>{order.customer}</p>
      <p className={`${styles.right ?? ""} ${styles.quiet ?? ""}`}>
        {formatPrice(order.total_cents)}
      </p>
    </li>
  );
}
