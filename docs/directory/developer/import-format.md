# Import format

The export bundle is one JSON object. The same format is accepted by **Flotille Manifest → Settings** (Directory tab) (Directory tab of Flotille Manifest → Settings), **Import / Export**, by
`POST /wp-json/flotille-manifest/v1/porter/import` (as `{ "bundle": … }`) and by `\Flotille\Manifest\Directory\Porter::import( $bundle,
$opts )`, so a script can prepare entries in bulk.

```json
{
  "format": "flotille-manifest",
  "version": 1,
  "generated": "2026-10-17T08:00:00+00:00",
  "site": "https://example.com/",
  "group": "",
  "schema": { "groups": {}, "types": { … }, "relations": [ … ] },
  "settings": { … },
  "entries": [
    {
      "slug": "claire-fraser",
      "type": "character",
      "title": "Claire Fraser",
      "content": "<!-- wp:paragraph --><p>A combat nurse from 1945…</p><!-- /wp:paragraph -->",
      "excerpt": "",
      "status": "publish",
      "date": "2026-10-17 01:09:00",
      "menu_order": 0,
      "tags": [],
      "thumbnail": "",
      "meta": {
        "also_known_as": [ "Claire Beauchamp", "Claire Randall", "Sassenach" ],
        "era": "time-traveller",
        "homeland": "england"
      },
      "featured": false
    }
  ],
  "relations": [
    { "key": "character_seasons", "from": "claire-fraser", "to": "season-1", "sort": 0, "meta": { "role": "main" } }
  ]
}
```

| Key | |
|---|---|
| `format`, `version` | `format` must be `"flotille-manifest"`, otherwise the bundle is refused (`flotille_manifest_bad_bundle`); `version` (1) is informational. |
| `schema` | The schema, in the shape of the `flotille_manifest_schema` option (see [Data model](data-model.md)). With `"group"` set, only that group's types and the relationships between them. |
| `settings` | Optional: the Directory's settings option. Applied only when asked. |
| `entries[]` | One object per entry. `slug` identifies it (it must be unique); `type` must be a type of the (merged) schema. `date` is GMT. `meta` holds field values by **field key** (not meta key), in the stored shapes; a `media` field holds a picture's URL. |
| `entries[].thumbnail` | Featured image URL, downloaded when the entry has no featured image yet. |
| `entries[].featured` | Featured entry: `false` (not featured), `true` (featured, no position) or a position (`1` comes first). Without the key, an import leaves the entry's current state alone. |
| `relations[]` | Links by entry **slug**: `key` (relationship key), `from`, `to`, `sort` (order on the "from" entry's page), `to_sort` (optional: order on the "to" entry's page), `meta` (edge attributes). |

## Options

| Option | Values | |
|---|---|---|
| `schema` | `merge` (default), `replace` | Merge adds the bundle's missing groups, types, fields and relationships; replace overwrites the schema. |
| `entries` | `update` (default), `skip` | What to do with an entry whose slug already exists. |
| `settings` | `true`, `false` (default) | Apply the bundle's settings (the site's uninstall choice is kept). |

## Rules worth knowing

- Values go through the same sanitising as the editor (`register_post_meta()` callbacks).
- For each "from" entry that has links in the bundle, its links of that relationship are replaced (`Relations::set_targets()`);
  a link whose `from` or `to` slug is neither in the bundle nor on the site counts as unresolved.
- Addresses without a position are geocoded after the entry is saved.
- `gallery` values are attachment ids and are imported as they are: only meaningful on the site they came from.
- The summary: `types_added`, `groups_added`, `relations_defs`, `created`, `updated`, `skipped`, `edges`, `unresolved`.
