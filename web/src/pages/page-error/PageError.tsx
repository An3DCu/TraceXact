import { usePageTitle } from "../../components/pageTitle";

/**
 * This component shows in place of a page that throws. The error's own text never reaches the page.
 */
export function PageError() {
  usePageTitle();

  return <p>This page couldn&apos;t load. Reload it to try again.</p>;
}
