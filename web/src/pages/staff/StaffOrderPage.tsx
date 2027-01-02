import { useParams } from "react-router";
import { ApiError } from "../../api/problem";
import {
  useMoveOrder,
  useStaffOrder,
  type NextStep,
  type StaffOrderPage as StaffOrder,
} from "../../api/staff";
import { AskFirst } from "../../components/AskFirst";
import { FormLine } from "../../components/form/FormLine";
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
  const next = order.next_step;

  return (
    <div className={styles.move}>
      <FormLine error={move.error} />
      {/* Someone else can move the order while the page asks. The key then drops the question. */}
      {next === null ? null : (
        <AskFirst
          key={next}
          label={buttonWords[next]}
          question={`${buttonWords[next]}? You can't take it back.`}
          isPending={move.isPending}
          onAsk={move.reset}
          onYes={(close) => {
            move.mutate(next, { onSettled: close });
          }}
        />
      )}
    </div>
  );
}
