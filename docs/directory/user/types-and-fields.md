# Types and fields

Everything here happens on **Flotille Manifest → Types & Fields**, which has three tabs: **Types & fields**, **Groups** and
**Relationships**. Changes are saved automatically a moment after you make them; the line at the top says "Saving…",
"All changes saved" or "Save failed — use Save now".

Only administrators (people who can manage the site's options) can change types and fields.

## Types

**Add type** asks for a name, then the type appears in the list with its slug, group, number of fields and of
relationships. **Edit** opens it:

| Setting | What it does |
|---|---|
| Label (singular) / Label (plural) | Names used in the admin and on the site ("Character" / "Characters"). |
| Slug | Lower-case name used in addresses (`/character/`) and in the storage key of every field of the type. Changing it later "orphans" existing values: they stay in the database but are no longer read. Choose it once. |
| Group | Puts the type in a separate directory (see [Groups](#groups)). |
| Description | Shown at the top of the type's archive page (`/character/`). |
| Members can claim & manage these entries | Shows a "Claim this listing" button on entries of this type. See [Claims and members](claims-and-members.md). |

A slug already used by another active plugin for its own public addresses (for example FluentCommunity's portal) is
refused with an explanation.

**Delete** removes a type from the schema. Its entries are not deleted and keep their stored values, but the plugin no
longer knows their fields: give them another type, or delete them yourself. (The type's term stays in the *Directory
types* taxonomy; remove it there if no entry uses it any more.)

## Fields

Each field of a type has:

| Setting | What it does |
|---|---|
| Label | The name shown in the editor and on the site. |
| Key | The technical name (`also_known_as`), made from the label until you change it by hand. Like the type slug, choose it once. |
| Type | What kind of value it holds (see the table below). |
| Required | The entry cannot be published while the field is empty: the editor marks the field with an asterisk, lists the empty required fields at the top of the Directory fields panel, and WordPress refuses to publish with a message naming them. Drafts can still be saved. |
| Repeatable | The field holds a list of values (several names, several genres). |
| Filter | Offers the field as a facet in the directory filters: visitors tick one or several values. |
| Member-editable | A member who manages the entry may change this field (their change is still reviewed). See [Claims and members](claims-and-members.md). |

Use the arrows to reorder fields (the order is the one used in the editor and on the site), the bin to delete one.

### Field types

| Type | Holds | In the editor | On the site |
|---|---|---|---|
| Text | A line of text | Text box; repeatable: tag-style list with suggestions from other entries | The text |
| Textarea | Several lines | Text area | Paragraphs |
| Rich text | Formatted text (bold, links…) | Text area; type the HTML yourself | The formatted text, cleaned of unsafe HTML |
| URL | A web address | Text box | A link |
| Email | An e-mail address | Text box | A `mailto:` link |
| Phone | A phone number | Text box (e.g. `+1 555 0100`) | A `tel:` link |
| Number | A number | Number box | The number |
| Year | A year | Number box | The year |
| Date | A date, as precise as you know it | `YYYY`, `YYYY-MM` or `YYYY-MM-DD` | Formatted with the site's date format |
| Boolean | Yes / no | Checkbox | "Yes" |
| Select | One choice from a list | Drop-down | The option's label |
| Country | A country | Drop-down of every ISO 3166 country | The country name |
| Colour | A colour | Colour picker | A colour swatch |
| Rating | 1 to 5 stars | Stars | Stars |
| Media | One picture from the media library | Picker: **Choose an image** / **Replace image**, **Remove** (repeatable: like a gallery) | The picture |
| Gallery | Several pictures | Gallery picker | A gallery |
| Address | A full address with its position on a map | Address search, or paste the address | The address line; maps, see [Maps and addresses](maps-and-addresses.md) |
| Group | A small table: several sub-fields per row | A row editor | A table or a list (block **Directory group field**) |

### Select options, with levels

A select field's options are typed one per line, as `value|label` (`scotland|Scotland`); a line without `|` uses the
same text for both. Values are what is stored; labels are what people see, so you can rename a label later without
touching the entries.

Options can be nested up to three levels: start a line with `-` to put it under the nearest option above, `--` to put
it under the nearest `-` option:

```
plugin|Plugin
-page-builder|Page builder
--blocks|Block-based
theme|Theme
```

Nested options appear as a tree in the filters. Each option finds the entries that use that exact value: give an
entry the most precise option that fits. A parent option that no entry uses itself appears as a heading, not a checkbox.

### Group fields (small tables)

A group field is a mini table: each row has the sub-fields you define (a discography: *Year*, *Album*, *Label*).
Sub-fields can be text, textarea, URL, e-mail, phone, number, year, date, boolean, select or country. Set **Min rows**
and **Max rows** (0 = no limit); turn **Repeatable** off for a single fixed row. Show it on the site with the
**Directory group field** block (table or list).

### What "empty" means for Required

A text, URL, select or date field is empty without a value; a repeatable field without any value; an address without its
line; a picture or rating not chosen; a yes/no field **not ticked** (so a required yes/no works like "I accept…"). A
number field always holds a number (0 by default), so Required has no effect on it.

In a small table, a sub-field can be required too: every row that has at least one cell filled needs it. A relationship's
link attributes can be required as well (see [Relationships](relationships.md)).

Imports are not checked. A member's new entry arrives as pending, and the check applies when someone publishes it.

### Validation (optional)

Text-like fields accept a **pattern** (a regular expression the value must match) and a minimum / maximum length;
number fields a minimum and maximum value. WordPress refuses to save a value that breaks a rule, and the editor shows
the error.

### Show this field only if…

A field can depend on other fields of the same type: "show *Active until* only if *Status* is not *Active*". Conditions
use **is**, **is not**, **contains**, **is greater than** and **is less than**, and all of them must match. A hidden
field is hidden in the editor and on the site.

This is a display rule, not a privacy setting: field values are public through the site's REST API (see
[Settings, privacy and data](settings-privacy-and-data.md)). Do not store private information in directory fields.

## Groups

A group is a self-contained directory on the same site, for example "Music" and "Companies". Types in different groups
never appear together in the admin list, the group's archive (`/directory-group/music/`) or a block limited to one group.

On the **Groups** tab: **Add group**, rename it, delete it (its types become ungrouped; entries and fields are not
touched). Assign a type to a group in its **Edit** dialog. In the admin, the entry list offers a group filter.

Without any group, every type is in one shared directory, which suits most sites.
