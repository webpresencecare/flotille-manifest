# Data model

The Pixel Wall part of Flotille Manifest stores everything with WordPress's own structures: two post types, one
taxonomy, post meta and one option; no custom table. Prefixes: `flotille_manifest_wall_` / `_flotille_manifest_wall_`
(data, hooks), `flotille-manifest-wall` (CSS classes, handles); text domain `flotille-manifest`. PHP namespace
`Flotille\Manifest\Wall` (`includes/wall/`). The part runs on a site when it is switched on in Settings, Flotille
Manifest (General tab); its data stays when it is switched off.

## Post types

| Post type | Holds | Shown in | REST |
|---|---|---|---|
| `flotille_mani_spot` | One logo on the wall. Title = sponsor name, featured image = logo, content = private notes, status and publish date = lifecycle (see below). | Flotille Manifest → Wall placements (block editor) | `/wp/v2/flotille_mani_spot`, for `manage_options` only |
| `flotille_mani_req` | One request sent by a member. Always `publish`; its own status is a meta. | Flotille Manifest → Wall requests (classic screen, read-only details) | none |

Both are not public (no front-end pages, no search, no rewrite rules). Every capability of both maps to
`manage_options` (`Post_Types::CAPABILITY`).

A placement's state (`Post_Types::placement_state()`) comes from its status, then its end date:

| `post_status` | State | Holds its area |
|---|---|---|
| `publish`, end date not passed | `live` | yes |
| `publish`, end date passed | `expired` | only if the `expiry_mode` setting is `reserve` |
| `pending` | `reserved` | yes |
| `future` | `scheduled` | yes (WordPress publishes it on its date) |
| anything else | `hidden` | no |

## Meta

Placements:

| Key | Value |
|---|---|
| `_flotille_manifest_wall_x`, `_flotille_manifest_wall_y`, `_flotille_manifest_wall_w`, `_flotille_manifest_wall_h` | Area in wall pixels (integers, snapped to the grid on save). |
| `_flotille_manifest_wall_url` | Sponsor website. |
| `_flotille_manifest_wall_link_name` | Name shown on hover and in the list (the title when empty). |
| `_flotille_manifest_wall_alt` | Logo alt text. |
| `_flotille_manifest_wall_end` | End date, `Y-m-d H:i` in the site's time zone, inclusive; empty = no end. |
| `_flotille_manifest_wall_price_paid` | Decimal string (`480`, `480.50`), or absent. |
| `_flotille_manifest_wall_conflict` | `1` while the area overlaps another one (spacing included). |
| `_flotille_manifest_wall_entry_id` | The directory entry the placement was made from. |

All but the last two are registered for REST (`show_in_rest`, edited by the block editor sidebar); the read-only REST field
`flotille_manifest_wall` adds `state`, `note` and `conflict`.

Requests:

| Key | Value |
|---|---|
| `_flotille_manifest_wall_x`, `_flotille_manifest_wall_y`, `_flotille_manifest_wall_w`, `_flotille_manifest_wall_h` | Area, snapped. |
| `_flotille_manifest_wall_status` | `reserved`, `approved`, `paid`, `expired`, `released`, `refunded`. |
| `_flotille_manifest_wall_entry_id`, `_flotille_manifest_wall_user` | The entry the area is for, and the member who asked. |
| `_flotille_manifest_wall_price_quote` | The price when asked, as text. |
| `_flotille_manifest_wall_amount` | Amount due, decided at approval (area price minus the sponsor credit, never below 0). |
| `_flotille_manifest_wall_pay_by` | Pay-by date (timestamp); the daily task expires the request after it. |
| `_flotille_manifest_wall_order`, `_flotille_manifest_wall_paid_at` | FluentCart order ID, and when it was paid (or marked paid). |
| `_flotille_manifest_wall_paid_by` | The order that paid it (0: marked paid by hand); a refund or cancel of another order changes nothing. |
| `_flotille_manifest_wall_prev_until`, `_flotille_manifest_wall_set_until` | The entry's sponsor end before and after this payment: a refund puts the earlier one back only if the end is still the one it set. |
| `_flotille_manifest_wall_placement_id` | The placement made at approval. |
| `_flotille_manifest_wall_conflict` | `1` when the area was invalid or taken when sent: the request holds no space. |

## Taxonomy

`flotille_manifest_wall_cat`: hierarchical, on both post types, shown under Flotille Manifest → Wall categories, in REST (the editor's
Categories panel). Term capabilities need `manage_options`.

## Option

`flotille_manifest_wall`, one array (defaults in `Settings::defaults()`): `canvas_w`, `canvas_h`, `snap`, `buffer`,
`min_w`, `min_h`, `price_per_pixel`, `logo_field` (`featured` or a picture field's key), `link_field` (`entry` or a URL
field's key), `join_page` (page ID, 0 = the sign-in page), `expiry_mode` (`free` | `reserve`),
`reserved_label`, `scheduled_label` (empty = translated default), `rel`, `grid_color`, `reserved_color`. Saved from
the Pixel Wall tab of Flotille Manifest, Settings through the REST route `/flotille-manifest/v1/wall-settings`, and
checked by `Settings::sanitize()`. Nothing is stored before the settings are first saved. "Delete data on uninstall"
is the plugin's own setting (`flotille_manifest_settings`), for both parts. The sponsor price, the period and the days
to pay are Directory settings (`flotille_manifest_directory`: `sponsor_price`, `period_months`, `pay_days`); amounts
are in FluentCart's store currency.

## Browser storage

No cookie. `flotille-manifest-wall-view` (localStorage, written by the wall's script) holds the chosen view, until
cleared (not kept when the browser refuses storage).

## Blocks

| Block | Kind |
|---|---|
| `flotille-manifest/pixel-wall` | The wall. Dynamic; `align` wide/full, margin; one per post; inner blocks: one `flotille-manifest/pixel-wall-sponsors`. |
| `flotille-manifest/pixel-wall-sponsors` | Sponsor list (attributes `orderBy`: up to four `{key, dir}` with keys `name`, `date`, `category`, `price`; `groupByCategory`). |
| `flotille-manifest/pixel-wall-sponsor-template` | Repeats its inner blocks for each sponsor of a group. |
| `flotille-manifest/pixel-wall-sponsor-group-title`, `-sponsor-logo`, `-sponsor-name`, `-sponsor-categories`, `-sponsor-date`, `-sponsor-price` | Card blocks, dynamic, reading the `postId` context. |

All in the inserter category `flotille-manifest` (shared with the Directory's blocks), registered from the plugin's
block manifest only while the Pixel Wall runs on the site. Icons come from `@wordpress/icons`. The list passes its current group to its inner blocks as the block
context `flotille-manifest/wallSponsorGroup` (`{id, name, items}`; id -1 = not grouped, 0 = sponsors without a category).

Scripts, built with `@wordpress/scripts` from `src/` into `build/`:

- each block's editor script and style come from its folder, `src/blocks/pixel-wall*/` (the Sponsor List's script
  registers the eight sponsor blocks);
- the wall in the visitor's browser is a script module on the Interactivity API (`src/blocks/pixel-wall/view.js`,
  store `flotille-manifest/pixel-wall`); `Block::render()` writes its directives, context and state
  (`wp_interactivity_state()`), so the logos show without JavaScript too;
- the placement editor's panels: `flotille-manifest-wall-placement-editor` (`src/wall/placement-editor/`).

## REST routes

| Route | Who | What |
|---|---|---|
| `GET /flotille-manifest/v1/wall/sponsors?order=name:asc,price:desc&group=1` | `edit_posts` | The editor preview of the sponsor list: groups and live sponsors. The price paid is included only for `manage_options`. |
| `POST /flotille-manifest/v1/wall/requests` (`x`, `y`, `w`, `h`, `entry`) | signed-in owners of a published entry (others: 401 or 403) | Records a request: the area is snapped and checked again (outside the wall: 400, taken: 409). Answers `{id, rect}` with 201. |
| `GET`, `POST /flotille-manifest/v1/wall-settings` | `manage_options`, while the wall runs on the site | The settings (`values`), whether the Directory runs (`directory`), the logo and link choices from the Directory schema (`logo`, `link`), the published pages (`pages`), the default labels (`labels`), the widest canvas (`maxWidth`), the currency sign (`currency`) and whether FluentCart is active (`cart`). POST saves changed values and answers the same. |
| `/wp/v2/flotille_mani_spot` (and its autosaves) | `manage_options` | The block editor of placements. Refused to everyone else, reading included (private notes and prices). |

## Admin actions

`admin-post.php?action=flotille_manifest_wall_approve`, `flotille_manifest_wall_paid` (Mark as paid) and
`flotille_manifest_wall_release` (nonce + `manage_options`), from the Request details box and the list's row actions.

## Payments

`Flotille\Manifest\Payments` sells approved requests as FluentCart custom items: item ID 9 100 000 000 + the request
ID (also used as the item's synthetic post ID); the price is the stored amount, never from the browser. The daily cron
`flotille_manifest_daily` expires unpaid approvals. See [Sponsors and payments](../../directory/user/sponsors-and-payments.md).

## Editor preference

`flotille-manifest` / `placementPanelsOpened` in the user's block editor preferences: the placement panels are opened
once for each user, then the editor remembers what they do with them.
