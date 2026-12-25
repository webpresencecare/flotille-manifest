# Settings, privacy and data

## Settings

The Directory's settings are the **Directory** tab of **Flotille Manifest → Settings** (**Flotille Manifest → Settings** (Directory tab) opens
it). The tab saves by itself as you change things ("All changes saved"); **Save now** forces a save. Only
administrators can open it.

| Card | Settings | More |
|---|---|---|
| Geocoding | Photon endpoint URL (empty = the public photon.komoot.io) | [Maps and addresses](maps-and-addresses.md) |
| Maps | When maps load (after a click, the default, or at once), CARTO API key (with a link to request one), custom tile layer URL, custom attribution | [Maps and addresses](maps-and-addresses.md) |
| Ownership & claims | Directory owner, "managed by" display, claims and joining on/off, approval, FluentCRM tags, notification e-mails | [Claims and members](claims-and-members.md), [Joining the directory](joining.md) |
| Sponsors and payments | Sponsor price, period in months (default 12), days to pay after an approval (default 14) | [Sponsors and payments](sponsors-and-payments.md) |
| Import / Export | Download or apply a bundle | [Import and export](import-export.md) |

Types, fields, relationships and groups are on **Flotille Manifest → Types & Fields**, see [Types and fields](types-and-fields.md).
Whether the Directory runs on the site, and whether its data is deleted on uninstall, are in the **General** tab (see
[below](#uninstall)).

## Who can do what

| Role | Can |
|---|---|
| Administrator | Everything: types and fields, settings, entries, reviews. |
| Editor | Create, edit, publish and delete every entry; review claims and member edits. Not types, fields or settings. |
| Directory Member | Edit the entries they manage, in a simplified admin; their text and field changes wait for review. |
| Others | Read the directory; with claims on, signed-in visitors can claim. |

The plugin gives administrators and editors their own rights on directory entries (`edit_flotille_mani_entries`,
`publish_flotille_mani_entries`…), separate from blog posts: a blog's authors and contributors cannot edit the
directory.

## What the plugin stores

- **Entries**: posts of the `flotille_mani_entry` type, with their field values as post meta
  (`flotille_manifest_<type>_<field>`), types and tags as terms (`flotille_manifest_type`, `flotille_manifest_tag`).
- **Links between entries**: the `{prefix}flotille_manifest_relations` table.
- **Claims and requests to join**: the `{prefix}flotille_manifest_claims` table: which account asked for which entry (or
  to join), its note, the decision, who decided and when.
- **Member edits waiting for review** (text, fields and relationship lists): a private field on the entry.
- **Featured entries**: two private fields on the entry (`_flotille_manifest_level`, `_flotille_manifest_featured_order`).
- **Sponsor requests** (same table as claims) and, on the entry, the paid sponsor's end date and the open request's
  payment (amount due, pay-by date, FluentCart order number, payment date).
- **Settings**: four options (`flotille_manifest_schema`, `flotille_manifest_directory` and two version numbers), and short-lived
  copies of address-search answers.
- **The Directory Member role** and the entry rights of administrators and editors.

## Privacy

- **Directory content is public.** Every field value of a published entry can be read through the site's REST API (with
  its links to other entries), like the entry's title and content, whether or not your pages display it. A field's
  "show only if" rule hides it on pages, not in the API. Do not store private information (private phone numbers, notes
  about people) in directory fields.
- **Members**: claims, requests to join and sponsor requests keep the account, the note they wrote and the decision;
  sponsor requests also their amount and FluentCart order number. E-mails go to the member's account address.
  Payments themselves go through FluentCart, which keeps its own order records.
- **Visitors**: the plugin sets no cookie and stores nothing about visitors. Maps make the visitor's browser connect to
  OpenStreetMap or CARTO (see [Maps and addresses](maps-and-addresses.md)); mention it in your privacy policy if your
  pages show maps.
- **Privacy policy**: the plugin adds a suggested text to **Settings → Privacy → Policy guide** (public listings, claims,
  reviewed edits, maps). Copy the parts you use into your policy.
- **Personal data tools**: **Tools → Export Personal Data** includes a person's directory claims, requests to join and
  sponsor requests (entry, status, note, dates, amount and order), the listings they manage and their edits waiting for
  review. **Tools → Erase Personal Data** deletes their
  claims, throws away their pending edits and hands the listings they manage back to the directory owner (the listings'
  content is kept: it belongs to the directory).

## Uninstall

Deactivating the plugin, or switching the Directory off, changes no data: entries, settings, the member role and every
link stay, and everything is back when you turn it on again.

**Deleting** the plugin (Plugins → Delete) also keeps everything, **unless** you first turn on **Delete data on
uninstall** in **Flotille Manifest → Settings**, General tab. This covers both parts of the plugin (the Pixel Wall's
data too), even a part switched off. With it on, deleting the plugin removes, on that site:

- every directory entry, with its field values, comments and revisions;
- the types and tags (their terms);
- the links and claims tables;
- the plugin's settings and cached address searches;
- your Site Editor copies of the plugin's three templates;
- the Directory Member role and the directory rights given to administrators and editors.

Pictures stay in the media library. Accounts are not deleted: former
members keep their account, without the member role.

On a network, each site follows its own setting: the data of sites where it is off is kept. When the plugin is
activated for the whole network, the network's setting (Network Admin → Settings → Flotille Manifest) can delete the
data on every site.

When a network administrator deletes a whole site for good (Network Admin → Sites), the links and claims tables of
that site go with it, provided the plugin is active for the whole network or on the main site. If it is active on
neither, those two tables stay in the database: the plugin's README (Deleting a site of a network) gives their names
and how to remove them.

Export the directory first (see [Import and export](import-export.md)) if you may want it back.
