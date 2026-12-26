/** This function opens a page outside the app. Stripe's page is one. */
export function leave(url: string): void {
  window.location.assign(url);
}
