# Data model

## Identifiers

| Thing | Name |
|---|---|
| Post type | `flotille_mani_entry` (own capability type `flotille_mani_entry` / `flotille_mani_entries`, `map_meta_cap`) |
| Type taxonomy | `flotille_manifest_type` (one term per schema type; slug = type slug, description = type description) |
| Tag taxonomy | `flotille_manifest_tag` |
| Field value meta | `flotille_manifest_<type>_<field>` (no leading underscore: visible to REST, bindings and `meta_query`) |
| Pending member edit | post meta `flotille_manifest_pending_changes` |
| Level | post meta `_flotille_manifest_level` (`featured` / `normal`) and `_flotille_manifest_featured_order` (int, 1 = first, absent = no position); registered for REST, writable with `edit_others_flotille_mani_entries` only |
| Sponsor status | post meta `_flotille_manifest_sponsor_until` (timestamp: featured until then; absent = not a paid sponsor; entries featured by hand have none and are never ended), `_flotille_manifest_sponsor_pay` (the open request's payment: `{ row, amount, pay_by, order, paid, prev_until }`), `_flotille_manifest_sponsor_paid` (one value per paid request: `{ row, order, prev, set }`, the order that paid it, 0 by hand, and the end before and after; a refund puts the end back only if it is still the one it set), `_flotille_manifest_sponsor_reminded` (the end already announced). Option `flotille_manifest_unmatched`: payments that matched no waiting request |
| Cron | `flotille_manifest_daily` (unpaid approvals expire, paid periods end, "ends soon"), unscheduled on deactivation and uninstall |
| Tables | `{prefix}flotille_manifest_relations`, `{prefix}flotille_manifest_claims` |
| Options | `flotille_manifest_schema`, `flotille_manifest_directory`, `flotille_manifest_db_version`, `flotille_manifest_caps_version`, `flotille_manifest_facets_changed` (change stamp of the facet index) |
| Transients | `flotille_manifest_geo_<md5>` (address searches, 15 minutes), `flotille_manifest_facets` (the facet index, see below) |
| Role | `flotille_manifest_member` ("Directory Member") |
| REST namespace | `flotille-manifest/v1` |
| Binding source | `flotille-manifest/field` |
| Blocks | `flotille-manifest/{list,list-map,filters,entry-card,map,related,fields,repeater,claim,my-listings,join}` |
| Query Loop variation | `flotille-manifest/query` (namespace attribute); editor filters in `query.flotilleManifest` (below) |
| Templates | `flotille-manifest//single-flotille_mani_entry`, `//archive-flotille_mani_entry`, `//taxonomy-flotille_manifest_type` |
| Text domain | `flotille-manifest` |

## The schema option

`flotille_manifest_schema`, read with `Schema::get()` and written with `Schema::save()` (which normalises, saves, registers
the meta, syncs the type terms and fires `flotille_manifest_schema_saved`):

```json
{
  "groups": { "music": { "slug": "music", "label": "Music" } },
  "types": {
    "character": {
      "slug": "character", "label": "Character", "plural": "Characters",
      "description": "People of the story.",
      "group": "", "claimable": false,
      "fields": [
        { "key": "also_known_as", "label": "Also known as", "type": "text",
          "required": false, "repeatable": true, "filterable": false, "member_editable": false,
          "help": "", "options": [], "validation": [], "showIf": [] },
        { "key": "era", "label": "Era", "type": "select", "repeatable": false, "filterable": true,
          "options": [ { "value": "time-traveller", "label": "Time traveller", "parent": "" } ] }
      ]
    }
  },
  "relations": [
    { "key": "character_seasons", "from": "character", "to": "season",
      "from_label": "Seasons", "to_label": "Characters", "cardinality": "many_to_many",
      "edge_fields": [
        { "key": "role", "label": "Role", "type": "select", "required": false,
          "options": [ { "value": "main", "label": "Main", "parent": "" } ] } ] }
  ]
}
```

- Field `type`: `text`, `textarea`, `rich_text`, `url`, `email`, `phone`, `number`, `year`, `date`, `boolean`, `select`,
  `country`, `color`, `rating`, `media`, `gallery`, `address`, `group`.
- A `group` field has `subfields` (same shape, types limited to `text`, `textarea`, `url`, `email`, `phone`, `number`,
  `year`, `date`, `boolean`, `select`, `country`) and `min` / `max` rows (0 = no limit). A group value is one row object,
  or a list of rows when the field is repeatable.
- `options[].parent` nests options (three levels at most).
- `validation`: `pattern`, `minLength`, `maxLength` (text-like), `minValue`, `maxValue` (numbers); enforced through the
  registered meta's REST schema.
- `showIf`: a list of `{ "field", "op", "value" }` (`op`: `is`, `is_not`, `contains`, `gt`, `lt`), all of which must match.
- `required` (fields, group sub-fields, edge fields) is enforced when an entry is published through the REST API
  (`Meta::require_fields()`); `cardinality` when links are saved (`Relations::check_cardinality()`). Imports are not checked.

## Field values

One post meta per field, registered with `register_post_meta()` (`single`, `show_in_rest` with a schema per type):

| Field type | Stored value |
|---|---|
| text, textarea, rich_text, url, email, phone, select, country, color | string (`rich_text` through `wp_kses_post`) |
| number, rating | number |
| year | string (`"1997"`) |
| date | string `YYYY`, `YYYY-MM` or `YYYY-MM-DD` |
| boolean | boolean |
| media | attachment id |
| gallery | array of attachment ids |
| address | object of strings: `formatted`, `house_number`, `street`, `city`, `county`, `state`, `postcode`, `country`, `country_code`, `lat`, `lng` (coordinates as strings, e.g. `"57.32"`) |
| group | a row object keyed by sub-field key, or an array of rows (repeatable) |
| any other repeatable field | array of the values above (gallery, address and group ignore `repeatable`) |

Read a raw value with `get_post_meta( $id, \Flotille\Manifest\Directory\Schema::meta_key( $type, $key ), true )`, and format it for display
with `\Flotille\Manifest\Directory\Format::value( $raw, \Flotille\Manifest\Directory\Schema::field( $type, $key ), $type )` (what the binding source does).

## Tables

`{prefix}flotille_manifest_relations`, one row per directed link:

| Column | |
|---|---|
| `id` | bigint, primary key |
| `relation_key` | the relationship's key |
| `from_id`, `to_id` | entry ids, `from` being the relationship's own direction |
| `sort` | order on the "from" entry's page |
| `to_sort` | order on the "to" entry's page; null until it is ordered there (last, by title) |
| `meta` | JSON object of edge attributes |
| `created` | datetime |

Unique key `(relation_key, from_id, to_id)`; indexes on `(relation_key, from_id, sort)` and `(relation_key, to_id, sort)`.

`{prefix}flotille_manifest_claims`: `id`, `entry_id`, `user_id`, `status` (`pending`, `approved`, `rejected`, `released`; sponsor rows also `paid`, `expired`, `refunded`),
`method`, `note`, `decided_by`, `created`, `decided`.

A request to join the directory is a row of the same table with `entry_id` 0 and `method` `join` (`Joins::METHOD`):
pending, then approved (the person gets the Directory Member role on the site) or rejected.

A sponsor request is a row with the entry's id and `method` `sponsor` (`Sponsors::METHOD`): `pending`, `approved`
(waiting for payment until the pay-by date), `paid`, `rejected`, `expired` (not paid in time) or `refunded`. Paid
rows are sold as FluentCart custom items with item ID 9 200 000 000 + the row id (see
[Sponsors and payments](../user/sponsors-and-payments.md)).

The schema version is `Install::DB_VERSION`; `Install::maybe_upgrade()` runs `dbDelta()` when it changes.

## Pending member edits

`flotille_manifest_pending_changes` on the entry:

```json
{ "fields": { "era": "18th-century" }, "title": "New title", "content": null, "excerpt": null,
  "relations": { "character_seasons|to": [ { "id": 12, "meta": { "role": "main" } } ] },
  "submitted_by": 42, "submitted_at": "2026-10-17 09:00:00" }
```

`null` means unchanged; `relations` holds the proposed list of each side the member changed (`<key>|to` or `<key>|from`). Applied by `Member_Edits::apply()`, removed by `Member_Edits::discard()`.

## Settings option

`flotille_manifest_directory` (`Settings::get()` / `Settings::save()`): `photon_url`, `carto_api_key`, `map_tile_url` (https tile
URL template, replaces CARTO), `map_tile_attribution` (plain text), `map_loading` (`click`, the default, or `load`),
`claim_enabled` (claims and joining), `claim_mode`
(`manual`, `auto_if_entitled`; read and saved as `manual` unless `fluentcrm_integration_enabled` is on and
`claim_required_tags` is not empty), `fluentcrm_integration_enabled`, `claim_required_tags`, `claim_edit_tags`,
`claim_featured_tags`, `notify_claimant`, `notify_admins_on_claim`, `notify_admins_email`, `main_user_id`,
`show_managed_by`, `managed_by_include_main_user`, `managed_by_link` (`none`, `author_archive`), `sponsor_price`
(decimal, store currency, default 0), `period_months` (default 12), `pay_days` (default 14). The last three apply to
Pixel Wall areas too.

## The facet index

The directory filters (their options, and the entries a filter keeps) read `Facet_Index`, not every entry's fields:
`types` (type slug to entry IDs), `values` (facet key to lowered value to entry IDs) and `labels` (the values as
written), for the published entries of the site. It is built once (a few queries per 500 entries) and kept in the
transient `flotille_manifest_facets` (one week at most) with the stamp it was built for: the option
`flotille_manifest_facets_changed` plus a hash of the schema's filterable fields. Saving, publishing, trashing or deleting
an entry, changing its `flotille_manifest_*` fields or its type, renaming or deleting a type, or changing which fields are
filters makes it stale; a request that changes entries writes a new stamp at its first change and again at its end, so
an index built by another request in between is not kept. The stamp is an option, not the object cache's
`last_changed`, so the index also lasts between requests without a persistent object cache.

## Capabilities

- Administrators and editors: `edit_`, `edit_others_`, `edit_private_`, `edit_published_`, `publish_`, `read_private_`,
  `delete_`, `delete_private_`, `delete_published_`, `delete_others_`, `create_` + `flotille_mani_entries`.
- `flotille_manifest_member`: `read`, `upload_files`, `create_flotille_mani_entries`, `edit_flotille_mani_entries`,
  `edit_published_flotille_mani_entries` (their own entries only, through `map_meta_cap` and ownership; no publish
  capability, so a new entry is submitted as pending). Both taxonomies accept `edit_flotille_mani_entries` for
  `assign_terms`, so members set the type of a new entry; a member's save of a published entry keeps its type and tags.
- Schema and settings: `manage_options`. Reviewing claims, requests to join, sponsor requests (and marking them paid)
  and edits: `edit_others_flotille_mani_entries`.

## Addresses

| URL | Query |
|---|---|
| `/entry/` | post type archive |
| `/<type-slug>/`, `/<type-slug>/page/N/` | `flotille_manifest_type=<type-slug>` |
| `/<type-slug>/<entry-slug>/` | the entry |
| `/directory-group/<group>/` | post type archive limited to the group's types |
| `/directory-type/<type-slug>/` | taxonomy archive (core) |
| `/directory-tag/<tag>/` | tag archive |

Directory filters in the query string: `flotille_manifest_search`, `flotille_manifest_types[]`, `flotille_manifest_facets[<field-key>][]`.

## Query Loop filters

A Directory entries Query Loop keeps the filters chosen in its "Directory filters" panel in its own `query` attribute:

```json
{ "namespace": "flotille-manifest/query", "query": { "postType": "flotille_mani_entry", "taxQuery": { "include": { "flotille_manifest_type": [ 12 ] } },
  "flotilleManifest": { "facets": { "kind": [ "prison", "battlefield" ] }, "featuredOnly": true } } }
```

`facets`: field key → values (lower case, as stored for filtering); any value of one field matches, every field must
match. `featuredOnly`: only featured entries (they keep their featured order). `Query_Filters::sanitize()` cleans it; the key is absent
when nothing is chosen.
