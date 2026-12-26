import { Link } from "react-router";
import { usePageTitle } from "../../components/pageTitle";

/** Payment ends here. The page doesn't wait for the order's status. */
export function ThanksPage() {
  usePageTitle("Thanks for your order");

  return (
    <>
      <h1>Thanks for your order</h1>
      <p>
        <Link to="/orders">See your orders</Link>
      </p>
    </>
  );
}
