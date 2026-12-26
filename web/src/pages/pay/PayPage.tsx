import { useState, type ReactNode } from "react";
import { Link, Navigate, useNavigate, useParams } from "react-router";
import {
  useMockButton,
  useMockPayment,
  type MockPayment,
} from "../../api/payments";
import { ApiError, UNREACHABLE } from "../../api/problem";
import { useSession } from "../../api/session";
import { Field } from "../../components/form/Field";
import { FormLine } from "../../components/form/FormLine";
import formStyles from "../../components/form/Form.module.css";
import { declined, fromPayment, text } from "../../components/form/forms";
import { usePageTitle } from "../../components/pageTitle";
import { Waiting } from "../../components/Waiting";
import { formatPrice } from "../../format";
import { NotFoundText } from "../not-found/NotFoundPage";
import styles from "./PayPage.module.css";

const name = "TraceXact test payment";
// This is the test number Stripe publishes. No card has it.
const testNumber = "4242424242424242";

/**
 * This page stands in for a payment provider's page. It has its own bar. No link leads away while
 * the payment is open.
 */
export function PayPage() {
  usePageTitle(name);
  const { id = "" } = useParams();
  const session = useSession();
  const payment = useMockPayment(id);

  if (session === "signedOut") {
    return <Navigate to="/sign-in" state={fromPayment(id)} replace />;
  }

  if (session === "unreachable") {
    return (
      <Bar>
        <p>{UNREACHABLE}</p>
      </Bar>
    );
  }

  if (payment.data === undefined) {
    return payment.error instanceof ApiError && payment.error.status === 404 ? (
      <main className={styles.page}>
        <NotFoundText />
      </main>
    ) : (
      <Bar>
        <Waiting error={payment.error} />
      </Bar>
    );
  }

  if (payment.data.status === "paid") {
    return <Navigate to="/thanks" replace />;
  }

  return (
    <Bar>
      {payment.data.status === "pending" ? (
        <PayForm payment={payment.data} />
      ) : (
        <p>
          This payment is over. <Link to="/cart">Back to your cart</Link>
        </p>
      )}
    </Bar>
  );
}

function Bar({ children }: { children: ReactNode }) {
  return (
    <div className={styles.page}>
      <header className={styles.bar}>
        <h1>{name}</h1>
      </header>
      <main>{children}</main>
    </div>
  );
}

function PayForm({ payment }: { payment: MockPayment }) {
  const navigate = useNavigate();
  const button = useMockButton(payment.id);
  const [isWrongNumber, setWrongNumber] = useState(false);

  function press(which: "pay" | "decline") {
    button.mutate(which, {
      onSuccess: (status) => {
        void (status === "paid"
          ? navigate("/thanks", { replace: true })
          : navigate("/cart", { replace: true, state: declined }));
      },
    });
  }

  return (
    <>
      <p>This is a test page. No money moves.</p>
      <dl className={styles.amounts}>
        {payment.lines.map((line, place) => (
          <Amount
            key={place}
            what={`${line.name} "${line.text}" x${String(line.quantity)}`}
            cents={line.price_cents * line.quantity}
          />
        ))}
        <Amount what="Delivery" cents={payment.delivery_cents} />
        <Amount what="Total" cents={payment.total_cents} />
      </dl>
      <form
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          // The number is checked here and goes nowhere.
          const number = text(event.currentTarget, "card").replace(/\s/g, "");
          setWrongNumber(number !== testNumber);

          if (number === testNumber) {
            press("pay");
          }
        }}
      >
        <Field
          name="card"
          label="Card number"
          type="text"
          autoComplete="off"
          inputMode="numeric"
          hint="Only the test number 4242 4242 4242 4242 works here."
          problem={isWrongNumber ? "Use the test number." : undefined}
        />
        <FormLine error={button.error} />
        <div className={styles.buttons}>
          <button
            type="submit"
            className={formStyles.button}
            disabled={button.isPending}
          >
            Pay {formatPrice(payment.total_cents)}
          </button>
          <button
            type="button"
            className={styles.decline}
            disabled={button.isPending}
            onClick={() => {
              press("decline");
            }}
          >
            Decline
          </button>
        </div>
      </form>
    </>
  );
}

function Amount({ what, cents }: { what: string; cents: number }) {
  return (
    <>
      <dt>{what}</dt>
      <dd>{formatPrice(cents)}</dd>
    </>
  );
}
