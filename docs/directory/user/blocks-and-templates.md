# Pages, blocks and templates

Flotille Manifest shows the directory with WordPress's own tools: block templates, a Query Loop variation, patterns, and a
handful of blocks. Everything can be moved, restyled and combined in the Site Editor and the block editor. A block theme
is needed for the templates (any block theme; Twenty Twenty-Five works).

## Automatic pages and templates

| Address | Template | Shows |
|---|---|---|
| `/entry/` | *Directory archive* | Every entry of the directory, as a grid of cards. |
| `/character/` (each type's slug) | *Directory type archive* | The entries of one type, with the type's description. |
| `/character/claire-fraser/` | *Directory entry* | One entry: title, type, featured image, description, fields, map, relationships, claim button. |
| `/directory-group/music/` | *Directory archive* | The entries of one group. |
| `/directory-tag/…/` | Your theme's tag archive | Entries with that tag. |

The three templates come from the plugin and appear in **Appearance → Editor → Templates**. Change them there like any
template: your version is saved in the site and wins over the plugin's; "Reset" brings the plugin's back. If your theme
ships its own `single-flotille_mani_entry.html` (or `archive-…`, `taxonomy-flotille_manifest_type.html`), the theme wins.

After changing a type's slug, visit **Settings → Permalinks** once if its new address does not open.

## Building a directory page

### The flexible way: filters + Query Loop + entry card

This is how the Characters and Places pages of the example are built:

1. **Directory filters**: search box, type chips and one facet per field marked **Filter**. In its settings, limit it to
   one group or to some types, and turn each control on or off.
2. **Query Loop** with the **Directory entries** variation: it lists directory entries, sorted by title, and comes with
   "Enhanced pagination" on, which the filters need to reload the results. In its settings, limit it to the same types
   as the filters (taxonomy filter *Directory types*).
3. Inside its post template, a **Directory entry card** block wraps each entry. Put anything inside the card: featured
   image, title, type, a **Directory fields** block, a bound paragraph. The card must stay: it is what the filters hide
   and show.

When a visitor types or ticks a value, the list and its pagination reload with the matching entries, and the address
changes (`?flotille_manifest_search=claire&flotille_manifest_facets[era][]=time-traveller`), so a filtered list can be bookmarked or shared.

A Query Loop built by hand (not from the variation) works too: wrap its items in a Directory entry card and turn on
**Enhanced pagination** in its Advanced settings.

### Fixed filters chosen in the editor

A Directory entries Query Loop can also be limited for good, without any visitor action: select the Query Loop and open
**Directory filters** in its settings.

- Tick values of the fields marked **Filter** (the panel offers the fields of the types the Query Loop is limited to):
  only the entries with those values are listed. Within one field, any ticked value matches (Prison *or* Battlefield);
  across fields, all must match (Town *and* France).
- **Featured entries only** lists only the [featured entries](#featured-entries-first), in their featured order.

The editor preview follows at once. On the site, a Directory filters block on the same page narrows these results
further: the visitor can never see entries outside them. Typical uses: a "Prisons" page, an "Our sponsors" strip on the
home page.

### The quick way: Directory list

The **Directory list** block is the same thing in one block: search, type chips, facets and a grid of cards (image, type,
fields, optional description field), with columns, order and the number of entries in its settings. It also reloads the
matching entries when a filter changes, but shows at most the number of entries you set (100 by default) and has no
pagination: for a large directory, prefer the Query Loop above.

## The blocks

| Block | Where | What it does |
|---|---|---|
| Directory filters | Any page | Search, type chips and field facets for a Directory entries Query Loop. |
| Directory entry card | Inside a Query Loop's post template | Wraps one entry so the filters can hide or show it. |
| Directory fields | Entry template, entry card | The entry's fields as a labelled list; choose fields to include or hide, columns, hide empty ones. |
| Related directory entries | Entry template | Every relationship of the entry (or one), each under its label, with edge attributes. Can follow a relationship up to 3 steps, see [Relationships](relationships.md#on-the-site). |
| Directory group field | Entry template | One group field (a small table) as a table or a list. |
| Directory map | Entry template | The entry's address on a map. See [Maps and addresses](maps-and-addresses.md). |
| Directory entries map | Any page | One map with a pin for every entry of the directory, a type or a group. |
| Directory list | Any page | All-in-one filterable grid. |
| Claim this listing | Entry template | The claim button for members. See [Claims and members](claims-and-members.md). |
| My directory listings | An account page | The listings a member manages, their pending claims, each listing's sponsor status (Become a sponsor, Pay now) and their Pixel Wall areas. See [Sponsors and payments](sponsors-and-payments.md). |
| Join the directory | A page for new members | Sign in or register, ask to join, then links to add or manage entries. See [Joining the directory](joining.md). |

Blocks that need an entry (fields, related, group field, map, claim) show a hint when they are placed outside one.

## Featured entries first

A **featured entry** comes first in directory lists: the automatic pages (`/entry/`, each type, each group, each tag),
every Query Loop of directory entries, and the Directory list block. Use it for what your site needs: sponsors and paid
listings, or entries you simply want to highlight (a partner, the newest member, a place to visit first). A site that
features nothing sees no difference.

### Their order

Featured entries are listed among themselves in an order you choose:

- **Flotille Manifest → Featured entries** lists them in their current order. Move a row with its ↑ ↓ buttons (or type
  positions), tick **Remove** to stop featuring an entry, then **Save order**: the entries are numbered 1, 2, 3… in that
  order.
- In an entry's editor, **Position among featured entries** sets its number directly (1 comes first).
- Featured entries without a number follow the numbered ones, in the list's own order.

After the featured entries, each list keeps its own order (by title, by date…). Related-entry lists keep their own
order.

### Featuring an entry

An entry becomes featured:

- when an editor or administrator ticks **Featured entry** in the editor's **Directory type** panel (members never see
  this box), optionally with its position;
- from the entry list: select entries, then **Bulk actions → Mark as featured** (they join the end of the featured
  order) or **Remove from featured**;
- when a member with one of the FluentCRM "featured" tags gets their claim approved (see
  [Claims and members](claims-and-members.md));
- when a member pays for the sponsor status, or for a Pixel Wall area: featured until the end of the paid period (see
  [Sponsors and payments](sponsors-and-payments.md)). Entries featured by hand have no end.

Featured cards carry the CSS class `is-featured` (on the Directory entry card and the Directory list's cards), for a
badge or a highlight in your theme:

```css
.flotille-manifest-entry-card.is-featured { outline: 2px solid currentColor; }
```

## Patterns

The **Directory** pattern category holds three starting points: **Directory grid** (cards with image, title, type and
fields), **Directory rows** (media beside text) and **Directory entry — detail layout** (for a custom entry template or
page).

## Showing one field anywhere: block bindings

The **Directory fields** block shows all the fields of an entry as a list. To show **one** field in a block of your own
choice instead (a Heading that displays a character's era, a Button whose link is a company's website), WordPress uses
*block bindings*: the block's text comes from the field.

1. Select the block (Paragraph, Heading, Button, Image…) in an entry, in the single-entry template or inside a Directory
   entries Query Loop.
2. In its settings, open **Attributes** and click the attribute to connect (`content` for a paragraph's text).
3. Choose **Directory field**, then the field. In an entry or a Query Loop item, the menu shows the fields of its type
   with their values; in a directory template (single entry, archive, type, tag), the fields of every type, each with
   the types that have it.

The block now shows the field's value, and its text can no longer be typed by hand: the value is edited in the entry's
Directory fields panel. To disconnect it, use the Attributes panel's ⋮ menu (Reset).

Group and gallery fields are not in the menu. For one cell of a group, or for the extra options below, edit the
binding in the code editor (⋮ → Code editor). A paragraph showing the character's era:

```html
<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"flotille-manifest/field","args":{"key":"era"}}}}} -->
<p></p>
<!-- /wp:paragraph -->
```

Optional arguments: `emptyText` (shown when the field is empty, e.g. `"present"`), `prefix` / `suffix` (around a
non-empty value), `part` for one piece of an address (`city`, `country`…), `sub` and `row` for one cell of a group field.
More in [Block bindings and the REST API](../developer/block-bindings.md).
