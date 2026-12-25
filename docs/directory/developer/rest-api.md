# REST API

Namespace `flotille-manifest/v1`. Every route needs an authenticated request (cookie + `X-WP-Nonce: wp_rest`, or an
application password). Public reading of the directory goes through core's routes (below).

## Reading the directory: core routes

Entries are a normal post type with `show_in_rest`:

- `GET /wp/v2/flotille_mani_entry` and `/wp/v2/flotille_mani_entry/<id>`: title, content, `flotille_manifest_type`,
  `flotille_manifest_tag`, and every field value in `meta` (`meta.flotille_manifest_<type>_<field>`).
- Each entry's links in the read-only field `flotille_manifest_links`: per relationship and side, the linked entries
  with their order and link attributes (only entries the reader may see). Details in
  [Block bindings and the REST API](block-bindings.md#fields-and-links-in-the-rest-api).
- `GET /wp/v2/flotille_manifest_type`, `/wp/v2/flotille_manifest_tag`: the type and tag terms.

Field values of published entries are public there, like titles and content. Writing meta follows core's rules
(`edit_post` on the entry), with the plugin's sanitising and the field's validation schema; a member's writes on their
own published entry are diverted into the review queue. Publishing (status `publish` or `future`) is refused with 400
`flotille_manifest_required_fields` while a required field, required table cell or required link attribute is empty. The
featured level is `meta._flotille_manifest_level` (`featured` / `normal`) and the featured position
`meta._flotille_manifest_featured_order` (1 = first, 0 = none), both writable only with `edit_others_flotille_mani_entries`.

The collection route also takes a `flotilleManifest` parameter, `{ facets: { <field key>: [ values ] }, featuredOnly: bool }`:
the Query Loop editor sends its block's `query.flotilleManifest` with it, so the preview shows the same entries as the site.

## Plugin routes

The Directory's routes below. The same namespace also holds the plugin's own settings routes (`/settings`: parts and
data on uninstall; `/network-settings`; `/wall-settings`) and the Pixel Wall's (`/wall/sponsors`, `/wall/requests`): see the
[Pixel Wall data model](../../wall/developer/data-model.md#rest-routes).

| Route | Method | Who | What |
|---|---|---|---|
| `/schema` | GET | `edit_posts` or `edit_flotille_mani_entries` | `{ schema, fieldTypes, cardinalities, countries }` |
| `/schema` | POST | `manage_options` | Body: the schema object itself. Saves it normalised (types without a slug or keyed field are dropped) and returns `{ schema }`. 400 when a type slug collides with another plugin's URLs. |
| `/directory-settings` | GET | `manage_options` | `{ settings, types, … }`: the settings option, the types with their fields, `claimModes`, `fluentCrmActive`, `fluentCrmTags`. |
| `/directory-settings` | POST | `manage_options` | Body: the settings object itself; returns `{ settings }` normalised. |
| `/porter/export` | GET | `manage_options` | `group` (string, default all), `settings` (bool): the export bundle. |
| `/porter/import` | POST | `manage_options` | `{ bundle, schema, entries, settings }` (`schema`: `merge` or `replace`; `entries`: `update` or `skip`; `settings`: bool): import summary. |
| `/entries` | GET | `edit_posts` or `edit_flotille_mani_entries` | `type` (required), `search`, `exclude` (comma-separated ids), `per_page` (20): entries for pickers. Unpublished entries only for those who can edit them. |
| `/field-values` | GET | `edit_posts` or `edit_flotille_mani_entries` | `type`, `key` (required), `limit` (50): distinct values of a field, most used first. Unpublished entries' values only with `edit_others_flotille_mani_entries`. |
| `/facets` | GET | `edit_posts` or `edit_flotille_mani_entries` | `types[]` (type slugs; none = every type): the values offered by the Query Loop's "Directory filters" panel, `{ facets: [ { key, label, options: [ { value, label, depth, selectable } ] } ] }`, built like the Directory filters block (fields marked Filter, values in use, nested select options with their depth). |
| `/geo/search` | GET | `edit_posts` or `edit_flotille_mani_entries` | `q` (required), `limit` (8): address suggestions through the Photon proxy. |
| `/relations/<key>` | GET | `edit_post` on `entry` | `entry`, `direction` (`to` default, `from`, or `both` for a symmetric relationship: one type, the same label on both ends, not one_to_many): `{ key, direction, targetType, label, edgeFields, items, max, pending }` (`max`: links this side may hold, 0 = no limit; `pending`: the list shown is the current member's change waiting for review). `items` holds only entries the current user may read: published ones, and others for which they have `read_post`. |
| `/relations/<key>` | POST | `edit_post` on `entry` | `entry`, `direction`, `targets`: replaces that side (with `both`, the whole list, whichever way each link is stored), in that order; each target is an id or `{ id, meta }`; targets the current user may not read (not published, no `read_post`) are left out. Optional `seen`: the linked ids the list was made from; stored links that are in neither `seen` nor `targets` stay (a page opened before they were made); stored links the current user may not read always stay, and on a side that allows one link they make the save fail with `flotille_manifest_cardinality` (never naming them). 400 `flotille_manifest_not_symmetric` for `both` on another relationship, 400 `flotille_manifest_wrong_entry_type` when the entry is not the type of that side, 400 `flotille_manifest_cardinality` when the list breaks the relationship's cardinality. For a member on their own published entry, the list is kept for review instead (`pending: true`). |
| `/claims` | GET | `edit_others_flotille_mani_entries` | `status` (`pending` default, `approved`, `rejected`, `released`): claims, requests to join and sponsor requests; each row has `kind` (`claim`, `join` or `sponsor`), and `entry: null` for a request to join. |
| `/claims` | POST | signed in | `entry` (required), `note` (at most 1,000 characters): claim an entry. |
| `/claims/<id>/approve`, `/claims/<id>/reject` | POST | `edit_others_flotille_mani_entries` | `note`: decide a claim or a request to join (the note is the rejection reason). |
| `/join` | POST | signed in | `note` (at most 1,000 characters): ask to join the directory. Refused when joining is off, the person is already a member, a request is already waiting, or the claim rule does not allow them. |
| `/claims/release` | POST | signed in (the owner) | `entry`: stop managing it. |
| `/sponsor-requests` | POST | signed in (the entry's owner) | `entry` (required), `note` (at most 1,000 characters): ask for the sponsor status of a published entry. Refused when a sponsor request of that entry is already open. Decided with `/claims/<id>/approve` and `/claims/<id>/reject` like the other rows (`kind`: `sponsor`). |

### Example: link two entries with an edge attribute

```http
POST /wp-json/flotille-manifest/v1/relations/character_seasons
X-WP-Nonce: …
Content-Type: application/json

{ "entry": 12, "direction": "to", "targets": [ { "id": 3, "meta": { "role": "main" } }, 4 ] }
```

The call replaces every `character_seasons` link of entry 12 on its "to" side (its seasons) with seasons 3 and 4.
Edge attributes are sanitised against the relationship's `edge_fields`. A link that stays keeps its order on the other
entry's page.
