# Hooks

All actions; the wall has no filter of its own. Payments themselves are handled by `Flotille\Manifest\Payments`
(FluentCart custom items) and call these actions through the request's own steps.

| Action | Arguments | When |
|---|---|---|
| `flotille_manifest_wall_request_created` | `int $request_id, array $rect, int $entry_id, int $user_id` | A member sent a request. `$rect` is the snapped area, `[ 'x' => 700, 'y' => 420, 'w' => 200, 'h' => 120 ]`. |
| `flotille_manifest_wall_request_approved` | `int $request_id, int $placement_id, float $amount` | A reviewer approved it: the placement exists (Pending Review), `$amount` is due (0: live at once). |
| `flotille_manifest_wall_request_paid` | `int $request_id, int $placement_id, int $end` | Paid through FluentCart or marked paid: the logo is live until `$end` (timestamp), the entry is a sponsor until then. |
| `flotille_manifest_wall_request_expired` | `int $request_id` | Approved but not paid by its pay-by date (daily task): the area is free again. |
| `flotille_manifest_wall_request_released` | `int $request_id` | A reviewer released it. |
| `flotille_manifest_wall_request_refunded` | `int $request_id` | Its FluentCart order was fully refunded or cancelled: the logo is off, the entry's sponsorship is back as it was. |

```php
add_action( 'flotille_manifest_wall_request_paid', function ( int $request_id, int $placement_id, int $end ) {
	// For example: thank the sponsor on a team channel, or add them to a CRM list.
}, 10, 3 );
```

The sponsor status of directory entries has its own actions (`flotille_manifest_sponsor_*`), listed in the
[Directory's hooks](../../directory/developer/hooks.md).

## Updates

The checks for updates from GitHub are one filter for the whole plugin, `flotille_manifest_update_checks` (see the
[Directory's hooks](../../directory/developer/hooks.md#updates)).
