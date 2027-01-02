import type { OrderLine, OrderStep } from "../../api/orders";
import type { Address } from "../../api/payments";
import { Amounts } from "../Amounts";
import styles from "./OrderParts.module.css";
import { Timeline } from "./Timeline";

interface OrderPartsProps {
  order: {
    steps: (OrderStep & { by?: string | null })[];
    lines: OrderLine[];
    delivery_cents: number;
    total_cents: number;
    address: Address;
  };
}

/**
 * This component shows an order's timeline, its lines and its address. The customer's page and the
 * staff's page both use it.
 */
export function OrderParts({ order }: OrderPartsProps) {
  const { address } = order;

  return (
    <>
      <div className={styles.box}>
        <Timeline steps={order.steps} />
      </div>
      <div className={styles.box}>
        <Amounts
          lines={order.lines}
          deliveryCents={order.delivery_cents}
          totalCents={order.total_cents}
        />
      </div>
      <div className={styles.box}>
        <p className={styles.address}>
          {address.name}
          <br />
          {address.street}
          <br />
          {address.postal_code} {address.city}, {address.country}
          <br />
          {address.phone}
        </p>
      </div>
    </>
  );
}
