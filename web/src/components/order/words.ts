import type { OrderState, TimelineWord } from "../../api/orders";

/** These are the words of a timeline. An order's own line uses them too. */
export const stepWords: Record<TimelineWord, string> = {
  ordered: "Ordered",
  paid: "Paid",
  declined: "Payment declined",
  timed_out: "Payment timed out",
  replaced: "Replaced by a newer order",
  no_page: "The payment page didn't open",
  making: "Being made",
  sent: "On its way",
  delivered: "Delivered",
};

const endWords: Record<NonNullable<OrderState["ended_by"]>, string> = {
  time: stepWords.timed_out,
  newer_order: stepWords.replaced,
  no_page: stepWords.no_page,
};

/** This function says in a few words where an order stands. */
export function stateWords(order: OrderState): string {
  switch (order.status) {
    case "pending":
      return "Waiting for payment";
    case "failed":
      return stepWords.declined;
    case "expired":
      // Some older orders don't say why they ended.
      return endWords[order.ended_by ?? "time"];
    case "paid":
      return stepWords[order.step ?? "paid"];
  }
}
