# Getting started

This walk-through builds a small directory from scratch: two types, a relationship, a few entries and the pages that
show them. It takes about fifteen minutes. The examples are a fan directory (characters and seasons of a television
series); use your own types instead.

The examples in these pages use characters and places from the Outlander television series and the novels by Diana
Gabaldon. They are examples only: Flotille Manifest is not affiliated with or endorsed by the author, Starz or Sony
Pictures Television.

## 1. Install and activate

1. Download `flotille-manifest.zip` from the [latest release](https://github.com/webpresencecare/flotille-manifest/releases/latest).
2. **Plugins → Add Plugin → Upload Plugin**, choose the zip, then **Activate**.

The Directory is one of Flotille Manifest's two parts and is on from the start (the other part, the Pixel Wall, is
switched on in **Flotille Manifest → Settings**, General tab). Everything is in the admin's **Flotille Manifest** menu. On the site's
first request the plugin creates its two tables, the **Directory Member** role, and gives administrators and editors
the rights to manage entries. Nothing else changes on your site.

The **Flotille Manifest** menu holds, in this order: **Directory entries**, **Add entry**, **Featured entries** (their
order), **Types & Fields** (what your entries are), **Claims & edits** (members' requests), **Submissions** (members'
new entries waiting for review), **Tags**; then the Pixel Wall's items when it is on; **Settings** last (tabs General,
Directory, Pixel Wall). Directory Members see only **Directory entries** and **Add entry**.

On a network (multisite), activate the plugin on each site that needs it, or for the whole network: each site keeps its
own directory and settings either way.

## 2. Create your types and their fields

Open **Flotille Manifest → Types & Fields**. The screen saves by itself as you work ("All changes saved"); **Save now** forces
a save.

1. **Add type** → name it *Character*. Click **Edit** on its row.
2. Check the labels (*Character* / *Characters*) and the slug (`character`). The slug becomes the address of the type
   (`/character/`) and part of every field's storage key: choose it now, avoid changing it later.
3. Under **Fields**, **Add field** for each thing you want to record:
   - *Also known as*: type **Text**, **Repeatable** on (a character has several names).
   - *Era*: type **Select**, with one option per line, `18th-century|18th century`, `20th-century|20th century`,
     `time-traveller|Time traveller`; turn **Filter** on so visitors can filter by it.
4. **Done**, then add a second type, *Season*, with a **Number** field *Season* and a **Date** field *First aired*.

All field types and switches are explained in [Types and fields](types-and-fields.md).

## 3. Link the types

Open the **Relationships** tab and **Add relationship**:

- **Key**: `character_seasons` (a technical name, never shown to visitors).
- **From type**: Character. **To type**: Season.
- **Label on "from" side**: *Seasons* (what a character's list is called). **Label on "to" side**: *Characters*.
- **Cardinality**: many_to_many.
- Optionally **Add edge attribute** *Role* (type select, options `main|Main`, `recurring|Recurring`, `guest|Guest`): it
  will be asked for each character–season link.

More in [Relationships](relationships.md).

## 4. Add entries

**Flotille Manifest → Add entry**:

1. Title: *Claire Fraser*. Write a short description in the content area.
2. In the sidebar, **Directory type**: Character. The **Directory fields** panel now shows the Character fields: fill
   them in.
3. **Save**. The **Relationships** panel needs a saved entry; then search for seasons and link them, choosing a role for
   each.

Add a few seasons the same way. You can link from either side: linking *Season 1* to Claire from the season shows the
link on both entries.

Tip: to fill a directory in bulk, import a file prepared elsewhere, see [Import and export](import-export.md).

## 5. Look at the automatic pages

With a block theme, these pages work at once:

- `/character/`: every character, as a grid of cards with their fields.
- `/character/claire-fraser/`: one entry, with its fields, its map (if it has an address) and every relationship.
- `/entry/`: the whole directory.

They come from the plugin's templates, which you can change in **Appearance → Editor → Templates** like any other template
(*Directory entry*, *Directory archive*, *Directory type archive*). See [Pages, blocks and templates](blocks-and-templates.md).

## 6. Build a page with filters

For a page such as "Characters" with a search box and filters:

1. Create a page and insert the **Directory filters** block; in its settings choose the type *Character*.
2. Below it, insert a **Query Loop** block and choose the **Directory entries** variation. In its settings, limit it to the
   type *Character* (taxonomy filter *Directory types*).
3. The variation comes with a ready card in its post template: a **Directory entry card** block holding the featured
   image, the title, the type and a **Directory fields** block. Change what is inside the card as you like; keep the
   card block itself, the filters need it.

Visitors can now search by name and tick values of every field marked **Filter**; the list and its pagination follow
their choice, and the address (`?flotille_manifest_search=…&flotille_manifest_facets[era][]=…`) can be bookmarked or shared.

For a quicker, all-in-one version, the **Directory list** block does the same in a single block.

## 7. Next steps

- Addresses and maps: [Maps and addresses](maps-and-addresses.md). For an interactive map, get a free CARTO key.
- People registering, joining and adding their own entries: [Joining the directory](joining.md).
- People claiming and updating their own entry: [Claims and members](claims-and-members.md).
- Settings, privacy, what happens on uninstall: [Settings, privacy and data](settings-privacy-and-data.md).
