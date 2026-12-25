# The sponsor list

The **Pixel Wall Sponsor List** block shows your live sponsors (published placements) as a list of cards. You choose the order,
can group the sponsors by category, and design the card with blocks, the way a Query Loop works.

## Where it goes

- **Inside the Pixel Wall block**, it is the wall's **List** view: visitors switch to it with the "List" tab above
  the wall. A new Pixel Wall block comes with one. If you remove it, the wall has no List tab; add it back with the
  **+** button under the wall in the editor (one list per wall).
- **Anywhere else** (an "Our sponsors" page, for example), it is an ordinary list, always visible.

When there is no live sponsor, the list shows nothing (and the wall has no List tab).

## Order

Select the Pixel Wall Sponsor List block; the **Order** panel in the sidebar has:

| Order by | Ascending | Descending |
|---|---|---|
| Name | A to Z | Z to A |
| Date added | oldest first | newest first |
| Category | A to Z | Z to A |
| Price paid | lowest first | highest first |

**Add a sort level** adds a "Then by" (up to four levels): sponsors with the same value on the first level are
ordered by the second, and so on. For example: Category, then Price paid (descending), then Date added (descending).

- **Name** is the placement's link name, or its title when the link name is empty.
- **Date added** is the placement's publish date: the day it went on the wall.
- **Category** uses a sponsor's first category (A to Z) when the list is not grouped.
- **Price paid** is the placement's "Price paid" field (see below).
- Sponsors without a value (no category, no price paid) always come last. Equal values end in name order.

## Group by category

Turn on **Group by category** (Groups panel) for one section per category, with the category name as its title:

- The groups follow the category names, A to Z, or Z to A when a "Category" level is set to descending.
- A sponsor in several categories appears in each of them.
- Sponsors without a category come last, under "Other sponsors" (select the **Sponsor group title** block to change
  that title, or its heading level).
- Everything inside the sponsor list repeats for each category. In the editor you see the first category only.

The **Sponsor group title** block shows nothing when the list is not grouped, so it can stay in place.

## Designing the card

All the sponsor list blocks are in the inserter's **Pixel Wall** group (search "pixel wall" to see them).

Inside the list, the **Sponsor template** repeats its blocks for each sponsor: design one card, every sponsor gets
it. The editor shows your real sponsors; the first card is the one you edit, click another card to edit it there.
With no live sponsor yet, sample text stands in.

Blocks for the card:

| Block | Shows | Settings |
|---|---|---|
| Sponsor logo | the logo, on a white box (as on the wall) | box width and height, link to the website, background, border |
| Sponsor name | the link name (or title) | linked to the website or not, paragraph or heading level, text styles |
| Sponsor categories | the categories | leave out the group's own category (on by default), separator |
| Sponsor date added | the publish date | date format (empty = the site's format) |
| Sponsor price paid | the price paid, in your currency | nothing is shown when the field is empty |

Any core block works around them (Group, Columns, Separator…). A block you leave out is not shown: for example,
in a list grouped by category, delete the Sponsor categories block if you do not want the other categories either.

The default card is a row with the logo, then the name (bold) and the categories (small). Its border comes from the
CSS class `flotille-manifest-wall-sponsor-card` on the outer Group block (Advanced panel): remove the class to drop it, or
set your own border on the Group. The Sponsor template's layout (grid by default, at least 14rem per card) is set
in its sidebar.

## Price paid

Each placement has a **Price paid** field (sidebar, panel "End date and price"). It is set to the amount paid when the
request is paid; you can change it, for example after a discount. Placements you create by hand start empty. The price paid
is only shown on the site where a Sponsor price paid block is added.

The placement's main area, under its title, is for **private notes**: write with blocks as in a post (links to the
order or invoice, contact details, the sponsor's directory entry…). They are only shown on the placement screen,
never on the site, and are not part of the personal data export or erasure (those work on requests).
