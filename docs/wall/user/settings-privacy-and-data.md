# Settings, privacy and data

## Settings

**Flotille Manifest → Settings**, Pixel Wall tab (administrators only; **Flotille Manifest → Settings** (Pixel Wall tab) opens it). Save with
**Save changes**.

| Setting | What it does | Default |
|---|---|---|
| Canvas width | Width of the wall, up to 1000 px: one wall pixel stays one screen pixel on a computer. | 1000 |
| Canvas height | Height of the wall, up to 5000 px. Need more room? Make the wall taller. | 1000 |
| Grid step | Areas and placements snap to this grid. | 10 |
| Spacing buffer | Space kept free around each placement and reservation, so logos never touch. | 10 |
| Minimum width / height | Smallest area a visitor can choose (never larger than the wall). | 20 × 20 |
| Price per pixel | The area's price (pixels × rate), shown while choosing and used when you approve. Amounts are in FluentCart's store currency. 0 = free. | 0 |
| When a placement passes its end date | **Free the space**, or **Keep the space reserved** (the area stays in the reserved colour). | Free |
| Label on reserved areas / not-yet-started areas | Your own text instead of "Reserved" / "Coming soon". Empty = the default text, in the site's language. | empty |
| rel attribute on sponsor links | The `rel` of every sponsor link (wall, card, sponsor list). | `nofollow sponsored noopener` |
| Grid line colour, Reserved area colour | Colours of the wall. | light grey, amber |
| Logo | Taken from the sponsor's directory entry: its featured image, or one of its picture fields. | Featured image |
| Logo links to | The entry's directory page, or one of its URL fields. | The entry's page |
| Page to join the directory | Offered to visitors who cannot choose an area yet: the page with the Join the directory block. None = the sign-in page. | None |

The sponsor price, the period and the days to pay are in the Directory tab ("Sponsors and payments"). Whether the plugin's data is deleted on uninstall is
set in the General tab (see [Uninstalling](#uninstalling)).

## Who can do what

| Who | Can |
|---|---|
| Administrators | Everything: settings, requests (Approve, Mark as paid, Release), placements, categories. |
| Editors, authors, contributors | None of the Pixel Wall items of the Flotille Manifest menu: requests hold members' details and placements are paid links. They can add the Pixel Wall blocks to the content they edit. |
| Members who own a published entry | Choose an area and send a request; see their request and pay in the My listings block. |
| Visitors | See the wall and the sponsors. |

Every Pixel Wall screen, action and REST route of placements needs the `manage_options` capability.

Note: anyone who can edit a post can add a **Sponsor price paid** block to it, and so show the prices paid on that
page. If the prices must stay private, leave the Price paid field empty.

## What the plugin stores

- **Requests**: posts of the `flotille_mani_req` type, with the area, the entry, the member's account, the price quoted,
  the amount due, the pay-by date, the FluentCart order number and the payment date.
- **Placements**: posts of the `flotille_mani_spot` type, with the area, link, link name, alt text, end date, price paid;
  the logo is a normal Media Library image; private notes are the post content.
- **Categories**: terms of the `flotille_manifest_wall_cat` taxonomy.
- **Settings**: one option, `flotille_manifest_wall`.
- In each administrator's editor preferences: whether the placement panels were opened once.

The list of every key is in [Data model](../developer/data-model.md).

## Cookies and the browser

The wall sets no cookie. The chosen view (Whole wall, Actual size, List) is remembered in the browser's local storage
(`flotille-manifest-wall-view`), never sent to the server. No tracking, no outside service in the visitor's browser.
FluentCart's checkout has its own cookies and terms.

## Privacy

- **Privacy policy text**: Settings → Privacy → "Policy guide" has a suggested paragraph about the Pixel Wall (members'
  requests and their payment).
- **Export Personal Data** (Tools): finds the requests of that person (by account) and exports their date, area, status, entry, amount due and order.
- **Erase Personal Data** (Tools): on those requests, removes who asked and the order link, and renames the request "Erased request" followed by its area.
  The area, entry, status and amounts stay, so the wall and its records are unchanged.

Not covered: placements (the sponsor's public name, link and logo, which you publish on purpose, and your private
notes) and FluentCart's own order records (FluentCart has its own tools).

## Uninstalling

Deactivating the plugin, or switching the Pixel Wall off, keeps everything. Deleting the plugin also keeps everything,
**unless** **Delete data on uninstall** was turned on first (Flotille Manifest → Settings, General tab): then both parts'
data is removed, the Pixel Wall's every placement, request and category and its settings included, even when the
Pixel Wall is switched off. Logos stay in the Media Library. On a network, each site follows its own setting; when the
plugin is activated for the whole network, the network's setting (Network Admin → Settings → Flotille Manifest) can
delete the data on every site.
