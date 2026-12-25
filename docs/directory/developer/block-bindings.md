# Block bindings and the REST API

## The `flotille-manifest/field` binding source

Registered with `register_block_bindings_source()`. Any block attribute that supports bindings (Paragraph and Heading
`content`, Button `text` and `url`, Image `url` and `alt`…) can show a field of the entry in context (`postId`,
`postType`): the single-entry template, or a Query Loop's post template.

```html
<!-- wp:heading {"metadata":{"bindings":{"content":{"source":"flotille-manifest/field","args":{"key":"era"}}}}} -->
<h2 class="wp-block-heading"></h2>
<!-- /wp:heading -->
```

| Argument | Meaning |
|---|---|
| `key` | The field key (required). The entry's type is read from the entry. |
| `emptyText` | Text when the value is empty, or when the field's show-if rule hides it (`"present"` for an open-ended year). |
| `prefix`, `suffix` | Wrap a non-empty value (`"suffix": " –"`). |
| `part` | For an address field: one part (`formatted`, `street`, `city`, `postcode`, `state`, `country`…). |
| `sub`, `row` | For a group field: one sub-field of one row (`row` defaults to 0). |

Values are formatted by `Format::value()`, as in the Directory fields block: a select's label, a date in the site's
format, "Yes" for a boolean, stars for a rating, the URL of a media field, the address line.

### In the editor

`src/directory/variations/bindings.js` registers the same source in the block editor (`registerBlockBindingsSource()`):

- `getFieldsList()` feeds the block's **Attributes** panel. On an entry or a Query Loop item (`postType` is
  `flotille_mani_entry`), the fields of the entry's type; in a directory template (`wp_template` whose id contains
  `-flotille_manifest_`), every type's fields, labelled "Field (Type, Type)" and listed once per key; nothing elsewhere.
  Group and gallery fields are left out; an address adds its City and Country parts. Every item is `type: 'string'`.
- `getValues()` shows the entry's value formatted like the server (select labels, "Yes", media URL, address line,
  `emptyText` / `prefix` / `suffix`); without an entry (a template), the field's label.
- `canUserEditValue()` is `false`: values are edited in the entry's Directory fields panel.

The schema comes from a small data store, `flotille-manifest/schema` (`src/directory/shared/schema-store.js`): `getSchema()` returns
`null` until its resolver has fetched `/flotille-manifest/v1/schema`, then the panel re-renders.

The `sub` / `row` arguments (one cell of a group) and the formatting arguments are not offered by the menu: set them in
the code editor, or in patterns and templates.

## Fields and links in the REST API

There is no GraphQL support: core's REST route for entries,
`/wp/v2/flotille_mani_entry`, has everything.

- **Field values**: every field is registered post meta (`flotille_manifest_<type>_<field>`, `show_in_rest`), so it is
  in the entry's `meta`, raw (not formatted). Format a value in PHP with `Format::value()`, as the binding source does.
- **Links**: the read-only field `flotille_manifest_links` lists the entry's links, one item per relationship and
  side: `relation` (the relationship's key), `direction` (`to`: the relationship's own direction; `from`: the other
  side; `both`: a symmetric relationship, one item), `label`, and `entries`, in the order chosen on the entry, each with
  `id`, `order` and `meta` (the link's attributes). Linked entries are listed only when the reader may see them (published, or editable by them).

```
GET /wp-json/wp/v2/flotille_mani_entry?search=Claire&_fields=id,title,meta,flotille_manifest_links
```

Like the pages, the REST API shows every field value of published entries; the show-if rules only hide fields on pages.
See also [REST API](rest-api.md).
