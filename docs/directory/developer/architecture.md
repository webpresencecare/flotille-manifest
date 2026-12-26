# Architecture

The Directory, one of Flotille Manifest's two parts, is a configurable directory built on WordPress's own pieces: one custom post type, post meta, taxonomies,
block templates, block bindings, the Interactivity API and DataViews. Its own code adds a schema (the site owner's types,
fields and relationships), an edge table for many-to-many links, and the editor and admin screens to manage both.

Requirements: WordPress 7.2+, PHP 8.4+. Block editor only (no classic-editor fallback); block theme for the templates.

## The pieces

```
Schema (option flotille_manifest_schema)      types → fields; relationships; groups
        │  Schema::save() → do_action( 'flotille_manifest_schema_saved' )
        ├─► Post_Types::sync_type_terms()  one flotille_manifest_type term per type (name + description)
        └─► Meta::register()               register_post_meta() per field: flotille_manifest_<type>_<field>

Entries (post type flotille_mani_entry)   title, content, featured image, tags (flotille_manifest_tag)
        ├─ type: one flotille_manifest_type term
        ├─ field values: post meta, show_in_rest (block editor, REST, bindings, meta_query)
        └─ links: {prefix}flotille_manifest_relations (Relations)

Display: block templates (Templates), patterns (Patterns), blocks (build/blocks/*), Query Loop variation with
         editor filters (Query_Filters), binding source flotille-manifest/field (Bindings, plus its editor field picker),
         formatting in one place (Format)
Admin:   Types & Fields + the Directory tab of the plugin's settings screen (React apps over the REST API), entry sidebar (editor plugin), review screen (Moderation)
Members: Claims, Joins (requests to join), Ownership, Member_Edits (moderation buffer, incl. relationship lists), Member_Admin (simplified admin),
         Entitlement (FluentCRM gate), Levels (featured-first ordering), Featured_Screen (order screen, bulk actions), Privacy (export / erase, policy text)
Bridges: Geocoding (Photon proxy), Porter (import / export)
```

### Why one post type

Every entry, whatever its type, is a `flotille_mani_entry` post; its type is a term of `flotille_manifest_type`. One post
type per directory type was rejected: `register_post_type()` caps names at 20 characters (`flotille_manifest_<type>` would
overflow), and one post type keeps relationships, queries, templates and REST in one place. The fields that differ
per type are a schema concern, not a post-type one.

### The schema

`Schema` reads and writes the `flotille_manifest_schema` option (see [Data model](data-model.md)), normalising everything on
save (allowed field types, keys, option hierarchy capped at three levels, show-if rules, edge fields). The Types & Fields
screen is a React app (`src/directory/types-fields/`, DataViews) that saves through `POST /flotille-manifest/v1/schema`.

Field values are registered as post meta per type and field, with a REST schema derived from the field type and its
validation rules, so core's REST layer enforces them for the block editor. Meta is re-registered idempotently
(`unregister_meta_key()` first) whenever the schema changes during a request.

### Relationships

Relationship definitions live in the schema; links live in `{prefix}flotille_manifest_relations`, one directed row per link
(`relation_key`, `from_id`, `to_id`, `sort`, `to_sort`, `meta` JSON for edge attributes), unique per key and pair.
`Relations` reads an entry's list (`links()`, direction `to`, `from` or `both`), replaces it (`set_links()`), follows a
symmetric relationship (`related()`) and purges an entry's links when it is permanently deleted; `get_to()`, `get_from()`,
`*_with_meta()`, `set_targets()` and `set_sources()` are one direction each. Each entry has its own order: `sort` on the
"from" entry's page, `to_sort` on the "to" entry's (null until it is ordered there: last, by title).
`Schema::is_symmetric()` (one type, the same label on both ends, not one_to_many) decides where `both` applies.
`Relations::side_limit()` / `check_cardinality()` enforce one-to-one and one-to-many on every REST save.

### Display

- `Templates` registers three block templates with `register_block_template()` (entry, archive, type archive); a theme's
  own template files win.
- Blocks are built with `@wordpress/scripts` into `build/blocks/*` and registered from the build's block manifest by
  the plugin's shared `Flotille\Manifest\Blocks` (only while the Directory runs on the site); the Directory's `Blocks`
  keeps the Query Loop variation and enhanced pagination. Server-rendered (`render.php`); the interactive ones use the Interactivity API (`viewScriptModule`).
- `src/directory/shared/list-store.js` is the shared `flotille-manifest/list` store used by the list, filters and entry-card blocks:
  instant hide/show from each card's context, then a debounced requery through the Interactivity Router
  (`flotille_manifest_search`, `flotille_manifest_types[]`, `flotille_manifest_facets[<key>][]` in the URL, read server-side by `Post_Types::filters_from_request()`).
  `Blocks::force_enhanced_pagination()` turns enhanced pagination on for any Query Loop of directory entries.
- `Format::value()` is the single formatter used by the binding source, the fields block and the lists.
- Maps: OpenStreetMap embed iframe as the no-JS baseline, hydrated to Leaflet (bundled) when tiles are configured
  (`Address::tiles_ready()`).

### Members and moderation

`Claims` stores claim requests in `{prefix}flotille_manifest_claims` and decides them; approving makes the member the entry's
`post_author` and gives them the `flotille_manifest_member` role (and the featured level, when entitled). `Member_Edits` intercepts a member's saves on their own
published entry (`wp_insert_post_data`, `add/update/delete_post_metadata`): title, content, excerpt and member-editable
fields go into the `flotille_manifest_pending_changes` blob (relationship lists too, from the REST route); the live row keeps its status, slug and date; the blob is applied
or discarded from the review screen. `Entitlement` decides who may claim or edit (FluentCRM tags, filters).

### Admin JavaScript

Three entry points besides the blocks (`build:directory` in `package.json`, from `src/directory/`): `types-fields`,
`editor` (the entry sidebar) and `variations` (loaded in every block editor: the Query Loop variation, its "Directory filters" panel, the binding
source's field picker and the `flotille-manifest/schema` data store). The Directory's settings screen
(`src/directory/settings/`) is a tab of the plugin's settings screen, built with it (`src/admin/settings/`). `@wordpress/dataviews` is bundled, not externalised: WordPress registers no
`wp-dataviews` script handle. Its stylesheet is copied to `build/directory/dataviews.css`, Leaflet's CSS, images and licence to `build/leaflet/`
(`bin/copy-assets.mjs`).

## Files

```
flotille-manifest.php  header, constants, class loading (both parts), boot, activation / deactivation
uninstall.php          opt-in data removal (both parts), every site of a network
includes/              the plugin's shared classes: Plugin, Settings, Blocks, Rest, Admin, Menu, Payments, Uninstall, Updater
includes/directory/    the Directory (namespace Flotille\Manifest\Directory), started by Part when it runs on the site:
  class-part.php          starts the part's classes
  class-install.php       tables (dbDelta), DB_VERSION upgrades
  class-schema.php        the schema option: read, normalise, save
  class-meta.php          register_post_meta per field, sanitising, REST schemas
  class-post-types.php    post type, taxonomies, rewrite rules, type terms, request filters
  class-relations.php     edge table API
  class-format.php        value formatting, facets
  class-bindings.php      block-binding source flotille-manifest/field
  class-blocks.php        block registration, Query Loop variation, enhanced pagination
  class-query-filters.php filters chosen in a Query Loop's "Directory filters" panel, /facets route
  class-templates.php     block templates
  class-patterns.php      patterns
  class-address.php       address values, map tiles
  class-geocoding.php     Photon proxy and geocode-on-save
  class-countries.php     ISO 3166 country list
  class-rest.php          flotille-manifest/v1 routes
  class-admin.php         Types & Fields screen, the Settings and Submissions menu links (Submissions: members' new entries waiting for review)
  class-entry-editor.php  entry sidebar, entry list columns and filters
  class-roles.php         capabilities and the member role
  class-ownership.php     who manages an entry
  class-claims.php        claims
  class-joins.php         requests to join (rows of the claims table)
  class-entitlement.php   FluentCRM gate
  class-member-edits.php  moderated member edits
  class-member-admin.php  simplified admin for members
  class-levels.php        featured level, featured order and featured-first ordering
  class-featured-screen.php Flotille Manifest → Featured entries (order) + entry-list bulk actions
  class-privacy.php       personal data exporter / eraser, privacy policy text
  class-moderation.php    Claims & edits review screen
  class-notifications.php claim, join and new-entry e-mails
  class-porter.php        import / export
  class-settings.php      the Directory's settings option
src/blocks/            every block of both parts; src/directory/ the Directory's admin and editor scripts
                       (built into build/, which is committed)
```

## Building

See the plugin's [README](../../../README.md#development): `npm run build` builds every part, and the checks
(PHPCS, PHPStan level 8, PHPUnit, Playwright) run locally and on every push.
