import { Link, Navigate, useLocation, useParams } from "react-router";
import { useOrder } from "../../api/orders";
import { ApiError, UNREACHABLE } from "../../api/problem";
import { useSession } from "../../api/session";
import { FormLine } from "../../components/form/FormLine";
import { fromPage } from "../../components/form/forms";
import { OrderParts } from "../../components/order/OrderParts";
import { PaymentLink } from "../../components/order/PaymentLink";
import { stateWords } from "../../components/order/words";
import { usePageTitle } from "../../components/pageTitle";
import { Waiting } from "../../components/Waiting";
import { NotFoundText } from "../not-found/NotFoundPage";

/** This page shows one of the customer's own orders with its timeline. */
export function OrderPage() {
  const { id = "" } = useParams();
  const { pathname } = useLocation();
  const session = useSession();
  const order = useOrder(id);
  const isMissing =
    order.error instanceof ApiError && order.error.status === 404;
  usePageTitle(isMissing ? undefined : "Your order");

  if (session === "signedOut") {
    return <Navigate to="/sign-in" state={fromPage(pathname)} replace />;
  }

  if (isMissing) {
    return <NotFoundText />;
  }

  return (
    <>
      <h1>Your order</h1>
      {session === "unreachable" ? (
        <p>{UNREACHABLE}</p>
      ) : order.data === undefined ? (
        <Waiting error={order.error} />
      ) : (
        <>
          <p>
            {stateWords(order.data)}
            {order.data.payment_url === null ? null : (
              <>
                {" "}
                <PaymentLink url={order.data.payment_url} />
              </>
            )}
          </p>
          <FormLine error={order.error} />
          <OrderParts order={order.data} />
        </>
      )}
      <p>
        <Link to="/orders">All your orders</Link>
      </p>
    </>
  );
}
