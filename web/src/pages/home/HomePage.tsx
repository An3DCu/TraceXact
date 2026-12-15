import { Link } from "react-router";
import { usePageTitle } from "../../components/pageTitle";

export function HomePage() {
  usePageTitle();

  return (
    <>
      <h1>Laser engraving to order</h1>
      <p>
        Pick a piece and give it a line of your own. Ordering opens in a later
        version.
      </p>
      <p>
        <Link to="/catalog">See the catalog</Link>
      </p>
    </>
  );
}
