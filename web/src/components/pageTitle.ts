import { useEffect } from "react";

const siteName = "TraceXact";

/**
 * This hook sets the tab's title. A page with a name reads like "Catalog · TraceXact".
 */
export function usePageTitle(pageName?: string): void {
  useEffect(() => {
    document.title =
      pageName === undefined ? siteName : `${pageName} · ${siteName}`;
  }, [pageName]);
}
