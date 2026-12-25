# Hooks

All hooks are prefixed `flotille_manifest_`. Classes live in the `Flotille\Manifest\Directory` namespace.

## Filters

### Schema and display

| Filter | Arguments | Use |
|---|---|---|
| `flotille_manifest_countries` | `array $names` (ISO 3166 English short names) | Replace or extend the country list of `country` fields. |
| `flotille_manifest_map_tile_url` | `string $url` (the custom tile layer URL setting, or CARTO with its key) | Interactive-map tile URL template (`{s}`, `{z}`, `{x}`, `{y}`). A filtered value is used as is: the CARTO key is not appended, and the map counts as ready. |
| `flotille_manifest_map_tile_attribution` | `string $html` | Attribution shown on interactive maps; keep it in step with the tile URL. |
| `flotille_manifest_map_provider` | `string $name` (CARTO, OpenStreetMap, or the tile server's host name) | The map service named in the box shown before "Show the map" (with the "Load after a click" setting). |
| `flotille_manifest_author_archive_post_types` | `array $post_types` | Post types listed on an author archive (directory entries are added so "managed by" links show the member's listings). |

### Joining

| Filter | Arguments | Use |
|---|---|---|
| `flotille_manifest_can_join` | `bool $allowed`, `int $user_id` | Whether a signed-in user may ask to join (default: joining is on and the claim rule allows them). |
| `flotille_manifest_join_auto_approve` | `bool $auto`, `int $user_id` | Whether a request to join is approved at once (default: the approval mode is *Automatic when the account is entitled*, which needs a FluentCRM tag rule). |

### Claims, ownership and entitlement

| Filter | Arguments | Use |
|---|---|---|
| `flotille_manifest_entitlement_allowed` | `bool $allowed`, `int $user_id`, `array $context` (`entry_id`, `channel`: `claim` or `edit`) | Final say on whether an account may claim (`claim`) or edit (`edit`). Default: FluentCRM tags when the integration is on, otherwise any signed-in account. |
| `flotille_manifest_entitlement_level` | `string $level`, `int $user_id`, `array $context` | `normal` or `featured`; a featured-level claimant's approved entry becomes featured. |
| `flotille_manifest_can_claim` | `bool $can`, `int $user_id`, `int $entry_id` | After the master switch, the type's claimable flag and entitlement. |
| `flotille_manifest_can_edit_entry` | `bool $can`, `int $user_id`, `int $entry_id` | Whether an owning member may edit their entry (edit tags). |
| `flotille_manifest_claim_auto_approve` | `bool $auto`, `int $user_id`, `int $entry_id` | Approve a claim at once (default: approval mode "Automatic when the account is entitled", which needs a FluentCRM tag rule). |
| `flotille_manifest_system_user_ids` | `array $ids` | Accounts whose entries count as unclaimed, besides the directory owner (importers, bots). |

### E-mails

| Filter | Arguments | Use |
|---|---|---|
| `flotille_manifest_send_notifications` | `bool $send`, `string $event` (`claim_requested`, `claim_approved`, `claim_rejected`) | Return false to send no e-mail (e.g. send them from FluentCRM automations instead). |
| `flotille_manifest_notification_email` | `array $email` (`to`, `subject`, `message`, `headers`), `string $event`, `array $context` | Change a message; an empty `to` (or `false`) skips it. |

### Updates

| Filter | Arguments | Use |
|---|---|---|
| `flotille_manifest_update_checks` | `bool $enabled` | Turn the checks for updates from GitHub on or off (off by default when the plugin folder is a git working copy). One filter for the whole plugin, both parts. |

### Featured-first ordering

Any `WP_Query` with the query var `flotille_manifest_featured_first` set to true puts featured entries first, by their
position (`_flotille_manifest_featured_order`, ascending; featured entries without a position after the numbered ones), then
keeps the query's own order (a `posts_clauses` filter adds two `LEFT JOIN`s and an `ORDER BY` prefix). The plugin sets it on directory archives,
Query Loops of entries (`query_loop_block_query_vars`, priority 20) and the Directory list block; set it on your own
queries, or unset it in `pre_get_posts` / `query_loop_block_query_vars` to turn it off.

```php
new WP_Query( array( 'post_type' => 'flotille_mani_entry', 'orderby' => 'title', 'order' => 'ASC', 'flotille_manifest_featured_first' => true ) );
```

### Query Loop filters

`Query_Filters` applies a Query Loop's `query.flotilleManifest` (see [Data model](data-model.md#query-loop-filters)) on
`query_loop_block_query_vars` at **priority 9**, before the visitors' filters (`Blocks`, priority 10) narrow the result
further and before featured-first ordering (priority 20); in the editor preview, on `rest_flotille_mani_entry_query`. It
sets `post__in` (intersected with any `post__in` already there) and, for featured entries only, a `meta_query` on
`_flotille_manifest_level`. A filter of your own at priority 10 or later sees the narrowed arguments.

### Core hooks worth knowing

- `http_request_host_is_external`: allow a self-hosted Photon server on a private address (the plugin uses
  `wp_safe_remote_get()`).
- `render_block_data`: the plugin turns `enhancedPagination` on for Query Loops of directory entries (priority 9); an
  explicit `false` on the block is kept.

## Actions

| Action | Arguments | When |
|---|---|---|
| `flotille_manifest_schema_saved` | `array $schema` | After the schema is saved (meta registered, type terms synced). |
| `flotille_manifest_join_requested` | `int $join_id`, `int $user_id` | Someone asked to join. |
| `flotille_manifest_join_approved` | `int $join_id`, `int $user_id` | A request to join was approved (the person is a Directory Member of the site). |
| `flotille_manifest_join_rejected` | `int $join_id`, `int $user_id`, `string $reason` | A request to join was rejected. |
| `flotille_manifest_claim_requested` | `int $claim_id`, `int $entry_id`, `int $user_id` | A claim was made. |
| `flotille_manifest_claim_approved` | `int $claim_id`, `int $entry_id`, `int $user_id` | A claim was approved (the member owns the entry). |
| `flotille_manifest_claim_rejected` | `int $claim_id`, `int $entry_id`, `int $user_id`, `int $decided_by`, `string $reason` | A claim was rejected. |
| `flotille_manifest_claim_released` | `int $entry_id`, `int $user_id` | A member released an entry. |
| `flotille_manifest_member_edit_submitted` | `int $entry_id`, `array $blob` | A member's edit was stored for review. |
| `flotille_manifest_member_edit_applied` | `int $entry_id`, `int $decided_by` | A pending edit was applied. |
| `flotille_manifest_member_edit_discarded` | `int $entry_id`, `int $decided_by` | A pending edit was thrown away. |
| `flotille_manifest_sponsor_requested` | `int $row_id`, `int $entry_id`, `int $user_id` | A member asked for the sponsor status of their entry. |
| `flotille_manifest_sponsor_approved` | `int $row_id`, `int $entry_id`, `int $user_id`, `float $amount` | A sponsor request was approved; `$amount` is due by the pay-by date (0: sponsor at once). |
| `flotille_manifest_sponsor_rejected` | `int $row_id`, `int $entry_id`, `int $user_id`, `string $reason` | A sponsor request was rejected. |
| `flotille_manifest_sponsor_paid` | `int $row_id`, `int $entry_id`, `int $user_id`, `int $until` | Paid through FluentCart or marked paid: the entry is featured until `$until` (timestamp). |
| `flotille_manifest_sponsor_refunded` | `int $row_id`, `int $entry_id` | Its FluentCart order was fully refunded or cancelled: the previous end is restored. |
| `flotille_manifest_sponsor_expired` | `int $row_id`, `int $entry_id`, `int $user_id` | An approval was not paid by its pay-by date (daily task). |
| `flotille_manifest_sponsor_ended` | `int $entry_id` | The paid period ended: the entry is no longer featured (daily task). |
| `flotille_manifest_sponsor_ends_soon` | `int $entry_id`, `int $until` | A week before the end of the paid period (daily task, once per period). |
| `flotille_manifest_payment_unmatched` | `string $kind` (`wall` or `sponsor`), `int $id`, `int $order_id` | A FluentCart order paid a request no longer waiting for payment (expired, released, already paid); once per order and request. The reviewers get an e-mail. |

A paid Pixel Wall area also makes its entry a sponsor; the wall's own actions are in the
[Pixel Wall's hooks](../../wall/developer/hooks.md).

## Examples

Only people with a paid plan may ask to join:

```php
add_filter( 'flotille_manifest_can_join', function ( $allowed, $user_id ) {
	return $allowed && my_site_user_has_paid_plan( $user_id );
}, 10, 2 );
```

Use a self-hosted tile server for the interactive maps:

```php
add_filter( 'flotille_manifest_map_tile_url', fn() => 'https://tiles.example.com/{z}/{x}/{y}.png' );
add_filter( 'flotille_manifest_map_tile_attribution', fn() => '&copy; OpenStreetMap contributors' );
```

Post a message to your team chat when a claim arrives:

```php
add_action( 'flotille_manifest_claim_requested', function ( $claim_id, $entry_id, $user_id ) {
	my_team_chat_notify( sprintf( 'Claim #%d on "%s"', $claim_id, get_the_title( $entry_id ) ) );
}, 10, 3 );
```
