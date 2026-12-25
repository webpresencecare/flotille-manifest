# Import and export

A whole directory (its types, fields, relationships, entries and links) can be saved as one JSON file and loaded into
another site, or back into the same one. Use it to move a directory from a test site to the live site, to keep a copy, or
to prepare entries in bulk with a script.

Both are on **Flotille Manifest → Settings** (Directory tab) (the Directory tab of Flotille Manifest → Settings), in the **Import / Export** card at the bottom. Only administrators can use them.

## Export

1. **Scope**: the whole directory, or one group.
2. **Include settings**: also save the Directory's settings (geocoding, map key, claim and joining rules). The
   site's uninstall choice is a plugin setting (General tab) and never travels.
3. **Download bundle**: the browser saves `flotille-manifest-….json`.

The file holds:

- the schema: types, fields, groups and relationship definitions (all of them, or those of the chosen group);
- every entry of those types, whatever its status, with its slug, type, title, description, excerpt, status, date, order,
  tags, featured image (as a web address) and field values (a Media field's picture as a web address);
- every link between those entries, with its edge attributes.

The format is described for developers in [Import format](../developer/import-format.md).

## Import

1. **Choose** a bundle file.
2. **Schema**: *Merge* adds the types, fields and relationships the site does not have yet and keeps the others;
   *Replace* overwrites the whole schema with the bundle's.
3. **Existing entries**: entries are matched by slug. *Update in place* overwrites the ones that exist; *Skip* leaves them
   as they are. Entries not on the site are always created.
4. **Also import settings from the bundle** (when the bundle has them).
5. **Import bundle**. A summary tells how many types, groups and relationship types were added, how many entries were
   created, updated or skipped, and how many links were restored or could not be resolved (a link to an entry that is
   neither in the bundle nor on the site).

During the import:

- Featured images are downloaded from the addresses in the file into the media library, for entries without a
  featured image yet. **Media** field pictures are downloaded too, at every import that creates or updates the entry
  (re-importing the same bundle with *Update in place* adds new copies). This needs the original site to be reachable.
- **Gallery** fields travel as media-library ID numbers: their pictures are only right when the bundle is imported back
  into the site it came from.
- Addresses without a position are looked up, as when an entry is saved (see [Maps and addresses](maps-and-addresses.md)).
- For each entry that has links in the bundle, its links of that relationship (on the relationship's own side) are
  replaced by the bundle's; other links are kept.

Imports do not check the **Required** fields or the relationships' cardinality: check the imported entries before you
publish them, or rely on the check when someone next publishes one in the editor.

A large directory takes a while: keep the page open until the summary appears. Back up the site's database before
replacing a schema or updating many entries.
