import { useState } from "react";
import { useParams } from "react-router";
import { ApiError } from "../../api/problem";
import {
  useMoveOrder,
  useStaffOrder,
  type NextStep,
  type StaffOrderPage as StaffOrder,
} from "../../api/staff";
import { FormLine } from "../../components/form/FormLine";
import formStyles from "../../components/form/Form.module.css";
import { OrderParts } from "../../components/order/OrderParts";
import { stateWords } from "../../components/order/words";
import { usePageTitle } from "../../components/pageTitle";
import { StaffOnly } from "../../components/StaffOnly";
import { Waiting } from "../../components/Waiting";
import { NotFoundText } from "../not-found/NotFoundPage";
import styles from "./StaffOrderPage.module.css";

const buttonWords: Record<NextStep, string> = {
  making: "Start making it",
  sent: "Send it",
  delivered: "Mark it as delivered",
};

export function StaffOrderPage() {
  return (
    <StaffOnly>
      <OneOrder />
    </StaffOnly>
  );
}

function OneOrder() {
  const { id = "" } = useParams();
  const order = useStaffOrder(id);
  const isMissing =
    order.error instanceof ApiError && order.error.status === 404;
  usePageTitle(
    isMissing
      ? undefined
      : order.data === undefined
        ? "Order"
        : `Order by ${order.data.customer}`,
  );

  if (isMissing) {
    return <NotFoundText />;
  }

  if (order.data === undefined) {
    return <Waiting error={order.error} />;
  }

  return (
    <>
      <h1>Order by {order.data.customer}</h1>
      <p>{stateWords(order.data)}</p>
      <FormLine error={order.error} />
      <Move order={order.data} />
      <OrderParts order={order.data} />
    </>
  );
}

/** This component moves the order one step on. Its first press only asks. */
function Move({ order }: { order: StaffOrder }) {
  const move = useMoveOrder(order.id);
  const [asked, setAsked] = useState<NextStep | null>(null);
  const next = order.next_step;
  // Someone else can move the order while the page asks. The question then goes away.
  const isAsking = next !== null && asked === next;

  return (
    <div className={styles.move}>
      <FormLine error={move.error} />
      {next === null ? null : isAsking ? (
        <div
          role="group"
          aria-labelledby="move-question"
          className={styles.question}
        >
          <p id="move-question">
            {buttonWords[next]}? You can&apos;t take it back.
          </p>
          <div className={styles.buttons}>
            <button
              type="button"
              className={formStyles.button}
              disabled={move.isPending}
              onClick={() => {
                move.mutate(next, {
                  onSettled: () => {
                    setAsked(null);
                  },
                });
              }}
            >
              Yes
            </button>
            {/* The keyboard lands here. A held Enter key then moves nothing. */}
            <button
              type="button"
              className={styles.no}
              autoFocus
              disabled={move.isPending}
              onClick={() => {
                setAsked(null);
              }}
            >
              No
            </button>
          </div>
        </div>
      ) : (
        <button
          type="button"
          className={formStyles.button}
          onClick={() => {
            move.reset();
            setAsked(next);
          }}
        >
          {buttonWords[next]}
        </button>
      )}
    </div>
  );
}
