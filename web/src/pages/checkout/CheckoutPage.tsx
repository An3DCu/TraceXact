import { useMutation } from "@tanstack/react-query";
import { Link, Navigate, useNavigate } from "react-router";
import { useCart } from "../../api/cart";
import { checkOut } from "../../api/payments";
import { UNREACHABLE } from "../../api/problem";
import { useSession } from "../../api/session";
import { Field } from "../../components/form/Field";
import { FormLine } from "../../components/form/FormLine";
import formStyles from "../../components/form/Form.module.css";
import { fromCart, problemFor, text } from "../../components/form/forms";
import { usePageTitle } from "../../components/pageTitle";
import { Waiting } from "../../components/Waiting";
import styles from "./CheckoutPage.module.css";
import { leave } from "./leave";

const heading = "Where should it go?";

export function CheckoutPage() {
  usePageTitle(heading);
  const session = useSession();
  const { cart, error } = useCart();
  const navigate = useNavigate();
  // gcTime 0 drops the sent address once the page is gone.
  const start = useMutation({
    mutationFn: checkOut,
    gcTime: 0,
    onSuccess: async (url) => {
      const page = new URL(url);

      // The mock's page is a page of this app. Any other provider has its own address.
      if (page.origin === window.location.origin) {
        await navigate(page.pathname);
      } else {
        leave(url);
      }
    },
  });

  if (session === "signedOut") {
    return <Navigate to="/sign-in" state={fromCart} replace />;
  }

  if (session === "unreachable") {
    return (
      <>
        <h1>{heading}</h1>
        <p>{UNREACHABLE}</p>
      </>
    );
  }

  if (cart === null) {
    return (
      <>
        <h1>{heading}</h1>
        <Waiting error={error} />
      </>
    );
  }

  if (cart.lines.length === 0) {
    return (
      <>
        <h1>{heading}</h1>
        <p>
          Your cart is empty. <Link to="/catalog">See the catalog</Link>
        </p>
      </>
    );
  }

  return (
    <>
      <h1>{heading}</h1>
      <form
        className={styles.form}
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          const form = event.currentTarget;
          start.mutate({
            name: text(form, "name"),
            street: text(form, "street"),
            postal_code: text(form, "postal_code"),
            city: text(form, "city"),
            country: text(form, "country"),
            phone: text(form, "phone"),
          });
        }}
      >
        <div className={styles.fields}>
          <Field
            name="name"
            label="Name"
            type="text"
            autoComplete="name"
            problem={problemFor(start.error, "name")}
          />
          <Field
            name="street"
            label="Street"
            type="text"
            autoComplete="address-line1"
            problem={problemFor(start.error, "street")}
          />
          <Field
            name="postal_code"
            label="Postal code"
            type="text"
            autoComplete="postal-code"
            problem={problemFor(start.error, "postal_code")}
          />
          <Field
            name="city"
            label="City"
            type="text"
            autoComplete="address-level2"
            problem={problemFor(start.error, "city")}
          />
          <Field
            name="country"
            label="Country"
            type="text"
            autoComplete="country-name"
            problem={problemFor(start.error, "country")}
          />
          <Field
            name="phone"
            label="Phone"
            type="tel"
            autoComplete="tel"
            problem={problemFor(start.error, "phone")}
          />
        </div>
        <FormLine error={start.error} />
        <button
          type="submit"
          className={formStyles.button}
          disabled={start.isPending || start.isSuccess}
        >
          Continue to payment
        </button>
      </form>
    </>
  );
}
