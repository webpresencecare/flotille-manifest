/**
 * `flotille-manifest/entry-card`'s own view script module — just imports the
 * shared `flotille-manifest/list` Interactivity store, so it's registered even
 * on a page that uses `entry-card` without a `flotille-manifest/filters` (or
 * `flotille-manifest/list`) block also present.
 *
 * See `../../directory/shared/list-store.js`.
 */

import '../../directory/shared/list-store';
