import { Link } from "react-router";
import { pathHere } from "../../api/payments";

/** This component leads to the payment of an order that waits for it. */
export function PaymentLink({ url }: { url: string }) {
  const path = pathHere(url);

  return path === null ? (
    <a href={url}>Go to payment</a>
  ) : (
    <Link to={path}>Go to payment</Link>
  );
}
