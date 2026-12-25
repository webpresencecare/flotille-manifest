# Requests and placements

A **request** is what a member sends from the wall: an area and the directory entry it is for (see
[Members' requests](member-requests.md)). A **placement** is a logo on the wall. You approve requests, the member pays,
and the logo goes live for the period; you can also create placements by hand.

## The Overview

**Flotille Manifest → Pixel Wall** shows the counts (live, reserved, scheduled, expired placements, requests waiting, and how
much of the wall is used) and a small map of the wall: live placements in green, reserved in amber, scheduled in blue,
requests waiting as dashed boxes.

## Requests

**Flotille Manifest → Wall requests** lists every request with its area, sponsor (the entry, the member and the amount due), status and a
**Fits?** column.

A request goes through these statuses:

| Status | Meaning | Holds its area |
|---|---|---|
| Reserved | sent by a member, waiting for your review | yes |
| Approved | you approved it; waiting for payment until the pay-by date | yes (its placement is Pending Review) |
| Paid | paid (or marked paid by you): the logo is live for the period | yes |
| Expired | approved but not paid in time | no |
| Released | you turned it down or released it | no |
| Refunded | its order was fully refunded or cancelled in FluentCart | no |

**Fits?** (✓ or "Overlaps") says whether the area was valid and free when the request was sent. A request that does not
fit is kept and flagged, but **holds no space** and is not shown on the wall.

Open a request to see its **Request details**: status, the entry (linked), the member, the area, the price when asked,
the amount due, the pay-by date and the FluentCart order, if any.

The buttons (also as row actions in the list):

- **Approve** (a reserved request): checks the area is still free, creates the placement as **Pending Review** with
  the entry's logo, name and link (as set in the settings; nothing is downloaded), computes the amount due (the area's
  price, minus the sponsor price when the entry is already a paid sponsor, never below 0) and sets the pay-by date
  (today plus the days to pay set in the Directory tab). The member gets the payment link by email and in their
  **My listings** block. When nothing is due, the logo goes live at once.
- **Mark as paid** (an approved request): for a payment arranged outside FluentCart, or when FluentCart is not used.
  The logo goes live.
- **Release** (reserved or approved): turns the request down; its area is free again and its placement, if any, goes
  back to Draft. The request itself is kept.

Once paid (through FluentCart or by you), the placement is **Published**, its end date is set to the end of the period
(the period set in the Directory tab, 12 months by default), its **Price paid** is the amount paid, and the entry is a
sponsor until the same date.

A daily task expires approvals not paid by their pay-by date: the placement is taken off and the area is free again.
A full refund or a cancelled order in FluentCart takes the logo off and puts the entry's sponsorship back as it was
(unless a later payment, such as a renewal, moved its end). It only undoes what that order paid: a request marked paid
by hand stays paid when an older order is cancelled. A member whose card was declined can try the same order again.
A payment that arrives for a request no longer waiting for it (expired, released, already marked paid) gives nothing:
the request shows "Payment to check" and the reviewers get an e-mail, so you give the area by hand or refund the order.

An entry has one open request (waiting for review or for payment) at a time. Renewal is a new request (and a new
order) once the period ends.

You can also delete requests, like posts.

## Placements

**Flotille Manifest → Wall placements** lists every placement with its logo, area, link, state, categories and dates.

A placement is edited in the block editor, like a post:

- **Title**: the sponsor's name.
- **Featured image** (top of the sidebar): the logo.
- **Status and publish date**, see below.
- **Placement on the wall**: X and Y (from the top-left corner of the wall) and the width and height, in wall pixels.
  They snap to the grid when you save; a red notice warns when the area overlaps another placement, a reserved request
  or their spacing. Then the **Target URL** (the sponsor's website), the **Link name** shown on hover (the title when
  empty) and the logo's **alt text**.
- **End date and price**: the optional end date and time, the price of the area at the current rate, and **Price paid**
  (what the sponsor actually paid; see [The sponsor list](sponsor-list.md#price-paid)).
- **Categories**.
- The main area holds **private notes**, written with blocks (order or invoice links, contact details…). They are never
  shown on the site.

A logo with transparent pixels gets a warning, not a refusal: sponsors are asked for a solid image (WebP preferably).

## Statuses and dates

A placement follows its WordPress status:

| Status | On the wall | Holds its area |
|---|---|---|
| Published | the logo, live | yes |
| Pending Review | a reserved area ("Reserved"), no logo | yes |
| Scheduled (publish date in the future) | a "Coming soon" area until that date, then the logo goes live by itself | yes |
| Draft, Private, in the Trash | nothing | no |

The **start date** is the publish date. The **end date** is optional and inclusive: the logo is live through that day
and minute. After it, the placement is **expired**: the logo disappears, and the area is either freed or kept reserved,
as set in the Pixel Wall settings (**When a placement passes its end date**). Nothing is deleted: change the end date (or remove it)
to bring the logo back.

## Categories

**Flotille Manifest → Wall categories** works like post categories (with parents). A category belongs to both requests and
placements; set them on the placement, and they show in the wall's tips, the sponsor card and the sponsor list.
