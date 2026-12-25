# Relationships

A relationship links entries of one type to entries of another (or the same) type: characters to the seasons they
appear in, albums to their songs, companies to their people. You define each relationship once, then link entries in
the editor.

## Defining a relationship

**Flotille Manifest → Types & Fields → Relationships → Add relationship**:

| Setting | What it does |
|---|---|
| Key | Technical name (`character_seasons`), never shown to visitors. Choose it once: links are stored under it. |
| From type / To type | The two types. The "from" side is the relationship's own direction. |
| Label on "from" side | What the list is called on an entry of the "from" type ("Seasons" on a character). |
| Label on "to" side | What the list is called on an entry of the "to" type ("Characters" on a season). |
| Cardinality | How many links each side may hold, see below. |
| Edge attributes | Values that belong to each link, see below. |

### Cardinality: how many links

| Cardinality | "From" entry | "To" entry | Example |
|---|---|---|---|
| many_to_many | any number of links | any number of links | characters ↔ seasons |
| one_to_many | any number of links | **one** link | an album → its songs (a song is on one album) |
| one_to_one | **one** link | **one** link | a band → its best album |

The editor follows it: once a side holds its one link, the search box is replaced by "This relationship allows only one
linked entry here"; and linking an entry that already uses up its own side is refused with a message naming the entry it
is already linked to. Existing links made before a cardinality was changed are kept; the rule applies to the next change.
Imports are not checked.

### Edge attributes: values of the link itself

Some information belongs neither to the character nor to the season, but to the pair: the character's *role* in that
season. **Add edge attribute** defines one (label, key, type: text, textarea, URL, e-mail, phone, number, year, date,
yes/no, select or country). The editor then asks for it on every link, and the site shows it under each linked entry
("Role: Main"). Turn **Required** on for an attribute that every link must have: an entry cannot be published while one of
its links lacks it.

Examples:

- Character → Season, attribute *Role* (Main / Recurring / Guest).
- Character → Place, attribute *Connection* ("Born here", "Imprisoned", "Founds the settlement").
- Character → Character (*Relatives*), attribute *Relationship* ("Married", "Father and daughter").

### A type linked to itself

From type and to type can be the same: *Relatives* links characters to characters, *Influences* could link bands to
bands. Give both sides the same label ("Relatives") and an entry has one list, in the editor and on the site, whichever
entry each link was made from; give them different labels ("Owns" / "Owned by") and it has two lists. (A one_to_many
relationship always has two fields in the editor: its two ends hold a different number of links.)

With the same label on both sides, the Related directory entries block can also follow the links further, see
[On the site](#on-the-site).

## Linking entries

Open an entry in the editor; the sidebar's **Relationships** panel lists every relationship that applies to its type,
from either side:

1. **Save** the entry once (a new entry cannot be linked before it exists).
2. In a relationship's search box, type a few letters of the other entry and pick it.
3. Fill in the edge attributes, if the relationship has any.
4. Use the **Move up** / **Move down** arrows to change the order on this entry, **Remove** to unlink. Each entry has
   its own order: moving a link here changes nothing on the other entry's page. A link made from another entry comes
   last here, by title, until you move something.

Links are saved at once, without saving the entry. A Directory Member's changes are not saved but kept for review (see
[Claims and members](claims-and-members.md)). Linking from either side gives the
same link: link *Season 1* to Claire from Claire's page, and Claire appears among the characters of Season 1.

## On the site

- The **Related directory entries** block (in the plugin's entry template) shows every relationship of the current
  entry, each under its label; or only one relationship, if you choose it in the block's settings, with its direction,
  heading, featured images and number of columns.
- **Steps** (1, 2 or 3), for a type linked to itself with the same label on both sides: 1 lists the linked entries; 2 adds
  the entries linked to those; 3 goes one step further. A company linked to each of its products is enough for every
  product to list the company and all the other products. Nothing is stored for the entries found this way. Other
  relationships, and a block with a chosen direction, always list linked entries only.
- **Maximum number of entries** (50 unless you change it) limits a list with 2 or 3 steps; the furthest entries are left
  out.
- Linked entries keep the order you gave them on that entry. With 2 or 3 steps, the entries found further away follow,
  nearest first, then by title; to place one of them yourself, link it.
- Only published entries are listed: a draft or binned entry is hidden but keeps its links, and steps do not go through
  it.
- An entry that is permanently deleted (emptied from the bin) disappears from every list it was linked in.

Developers can also read links through the REST API (each entry's `flotille_manifest_links`), see
[Block bindings and the REST API](../developer/block-bindings.md) and [REST API](../developer/rest-api.md).
