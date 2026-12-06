import { useEffect } from "react";

const siteName = "TraceXact";

/**
 * Sets the tab's title. A page with a name reads like "Catalog · TraceXact".
 */
export function usePageTitle(pageName?: string): void {
  useEffect(() => {
    document.title =
      pageName === undefined ? siteName : `${pageName} · ${siteName}`;
  }, [pageName]);
}
