/**
 * `flotille-manifest/list`'s own view script module.
 *
 * The actual `flotille-manifest/list` Interactivity store — shared with the
 * standalone `flotille-manifest/filters` + `flotille-manifest/entry-card` blocks —
 * lives in `../../directory/shared/list-store.js`; this file just needs to import it
 * once so the store is registered whenever a `list` block is on the page.
 */

import '../../directory/shared/list-store';
