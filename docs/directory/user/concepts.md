# How Flotille Manifest thinks

Flotille Manifest turns a WordPress site into a directory of anything: people and companies, bands and albums, or, in the
example used for these pages, the characters, seasons and places of a television series. You decide what kinds of
things the directory holds and what is known about each of them; the plugin gives you the screens to fill it in, the
pages to show it, and the links between everything.

The examples in these pages use characters and places from the Outlander television series and the novels by Diana
Gabaldon. They are examples only: Flotille Manifest is not affiliated with or endorsed by the author, Starz or Sony
Pictures Television.

Five ideas are enough to understand it.

## 1. Entries

An **entry** is one thing in the directory: one character, one place, one company. Each entry has a title, an optional
description (the normal block-editor content), an optional featured image and tags, like any WordPress post. In
WordPress terms, every entry is a post of one post type, **Directory entry**, whatever its kind.

## 2. Types

A **type** says what kind of thing an entry is: *Character*, *Season*, *Place*, *Family*. You create types on
**Flotille Manifest → Types & Fields**. Each entry belongs to exactly one type, chosen in the editor's **Directory type** panel.

Each type has a singular and a plural label ("Character" / "Characters"), a slug used in addresses (`character`), an
icon, a description, and the switch that lets members claim entries of that type (see
[Claims and members](claims-and-members.md)).

A type gets its own pages automatically: `/character/` lists the characters and `/character/claire-fraser/` shows one
entry.

## 3. Fields

Every type has its own **fields**: what is known about an entry of that type. A Character has *Also known as*, *Era*
and *Homeland*; a Place has *Kind of place*, *Country* and a *Location* on a map; a Season has its *Number*, the novels
it is *Based on* and its *First aired* date.

Fields have a type of their own (text, number, date, country, address, select list, picture, gallery, rating, colour, a
small table…), and a few switches: required, repeatable (several values), offered as a **filter** on the directory list,
editable by members. See [Types and fields](types-and-fields.md).

Fields appear in the editor's **Directory fields** panel when you edit an entry, and on the site through the plugin's
blocks or through any core block bound to a field.

## 4. Relationships

A **relationship** links entries of two types to each other: characters *appear in* seasons, characters *have their
places*, seasons *take place in* places. You define relationships once, on **Types & Fields → Relationships**, and then
link entries in the editor's **Relationships** panel.

- A relationship has a **from** type and a **to** type, and a label for each side: on a character the list is called
  "Seasons", on a season the same links are called "Characters". You link from either side.
- It can be one-to-one, one-to-many or many-to-many.
- A link can carry its own **attributes**: the character's *role* in that season (main, recurring, guest), the
  *connection* between a character and a place ("Born here", "Imprisoned"). An attribute belongs to the pair, not to
  either entry.
- A type can be linked to itself: *Relatives* links characters to characters, with the *relationship* ("Married",
  "Father and daughter") on each link.

On the site, the **Related directory entries** block shows every relationship of the current entry, each under its own
heading. See [Relationships](relationships.md).

## 5. Groups (optional)

A **group** is a separate directory on the same site: "Music" and "Companies" can live side by side without their
entries ever mixing in lists, archives or searches. Most sites need no group at all. See
[Types and fields](types-and-fields.md#groups).

## Where things are

| You want to… | Go to |
|---|---|
| Define types, fields, relationships, groups | **Flotille Manifest → Types & Fields** |
| Add or edit entries | **Flotille Manifest → Directory entries / Add entry** |
| Show the directory on pages | Blocks and templates, see [Pages, blocks and templates](blocks-and-templates.md) |
| Maps and addresses | [Maps and addresses](maps-and-addresses.md) |
| Let people join and add their own entries | [Joining the directory](joining.md) |
| Let members claim and manage their entry | [Claims and members](claims-and-members.md) |
| Move a directory between sites | [Import and export](import-export.md) |
| Settings, privacy, uninstall | [Settings, privacy and data](settings-privacy-and-data.md) |

## What Flotille Manifest needs

- WordPress 7.2 or later, PHP 8.4 or later.
- The block editor, and a block theme for the automatic pages (any block theme: Twenty Twenty-Five works).
- Optional, free version enough: [FluentCRM](https://wordpress.org/plugins/fluent-crm/) to decide who may join and claim
  entries.
