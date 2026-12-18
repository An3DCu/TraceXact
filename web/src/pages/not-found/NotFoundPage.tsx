import { Link } from "react-router";
import { usePageTitle } from "../../components/pageTitle";

/**
 * This component shows the not-found text. An address the app doesn't know and an unknown item
 * both show it.
 */
export function NotFoundText() {
  return (
    <>
      <h1>There&apos;s nothing here.</h1>
      <p>
        <Link to="/catalog">Back to the catalog</Link>
      </p>
    </>
  );
}

export function NotFoundPage() {
  usePageTitle();

  return <NotFoundText />;
}
