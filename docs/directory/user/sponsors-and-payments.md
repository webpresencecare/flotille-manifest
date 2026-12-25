# Sponsors and payments

Listing an entry in the directory is free. Two things are paid, after your approval:

- the **sponsor status** of an entry: the entry is **featured** (shown first in directory lists) for the period;
- an **area on the Pixel Wall**: the entry's logo on the wall for the period. **A wall area includes the sponsor
  status.**

## Prices

Set in **Flotille Manifest → Settings**:

| Setting | Tab | Default |
|---|---|---|
| Sponsor price | Directory, Sponsors and payments | 0 (free once approved) |
| Period, in months | Directory, Sponsors and payments | 12 |
| Days to pay (after an approval) | Directory, Sponsors and payments | 14 |
| Price per pixel | Pixel Wall | 0 (free once approved) |

Amounts are in FluentCart's store currency.

**The price of a wall area** is its pixels × the price per pixel, minus the sponsor price when the entry is already a
paid sponsor at approval time, never below 0. Example: sponsor price 100, an area of 300: an entry not yet a sponsor
pays 300 and becomes a sponsor; an entry already a paid sponsor pays 200.

## The flow

1. **The member asks**: **Become a sponsor** in the My directory listings block, or an area chosen on the wall (see
   [Members' requests](../../wall/user/member-requests.md)).
2. **You approve** on Flotille Manifest → Claims & edits (sponsor) or Flotille Manifest → Wall requests (wall). The amount due is fixed at
   that moment.
3. **The member pays**: the payment link (**Pay now**) arrives by e-mail and shows in the My directory listings block,
   until the pay-by date (today plus the days to pay).
4. **Paid**: the entry is featured until the end of the period, and a wall area's logo goes live until the same date.
   A new payment while still a sponsor extends from the current end.
5. **At the end**: the logo comes off the wall and the entry is no longer featured. The member gets an e-mail a week
   before. Renewing is a new request and a new payment.

An approval not paid by its pay-by date **expires** (a daily task): a wall area is freed. A full refund or a cancelled
order in FluentCart undoes the payment: the logo comes off and the sponsorship goes back to what it was before.

Nothing due (a price of 0): the entry is a sponsor, or the logo live, as soon as you approve.

## With FluentCart

Install and activate [FluentCart](https://wordpress.org/plugins/fluent-cart/) (the free version is enough) on the site,
set up its store (currency, checkout page) and a payment method: Stripe, PayPal, or Offline ("Cash") for payments
arranged outside the site. Flotille Manifest needs no product: it sells each approved request as a FluentCart custom
item at the amount you approved. The member pays at FluentCart's checkout, signed in with their account; FluentCart
sends its own order e-mails, and its orders screen lists the payments. Coupons do not apply to these items.

The member can only pay their own approved request, once, before its pay-by date. Expiring an approval does not cancel
an order already started in FluentCart: cancel it there if needed.

## Without FluentCart

Everything works the same, except the payment link: the member sees "payment arranged with the site". When they have
paid you (bank transfer, invoice…), click **Mark as paid** on the request (Flotille Manifest → Wall requests) or the sponsor
request (Flotille Manifest → Claims & edits; administrators only). You can also do this with FluentCart active, for a payment
arranged outside it: cancelling the unused FluentCart order afterwards does not undo it.

A FluentCart payment for a request that no longer waits for it (expired, released, already marked paid) gives
nothing by itself: the request shows the order to check, the reviewers get an e-mail (whatever the e-mail settings),
and the hook `flotille_manifest_payment_unmatched` fires. Give the status or area by hand, or refund the order.
