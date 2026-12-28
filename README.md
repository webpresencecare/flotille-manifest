# Flotille Manifest - Directory and Pixel Wall

A directory with your own entry types, fields and links, run by its members, and a pixel wall where sponsors place their logo. Two parts in one plugin, each switched on or off per site.

| | |
|---|---|
| **Requires** | WordPress 7.2, PHP 8.4, a block theme for the directory's automatic pages; the Pixel Wall needs the Directory part |
| **Optional** | [FluentCart](https://wordpress.org/plugins/fluent-cart/) (free: online payment of sponsor status and wall areas; without it, you mark payments by hand), [FluentCRM](https://wordpress.org/plugins/fluent-crm/) (free: which contacts may join, claim, edit or be featured), a free [CARTO](https://carto.com/basemaps/) key or your own tile server (interactive maps) |
| **Stable tag** | 0.3.9 |
| **License** | GPL-2.0-or-later |

## What it does

**Directory** (on when the plugin is activated on a site):

- Entry types with their own fields (18 field types, small tables, required fields, validation, "show only if" conditions, nested options), groups for separate directories on one site. Flotille Manifest, Types & Fields.
- Links between entries (one-to-one, one-to-many, many-to-many, a type with itself), with an order and attributes per link (the role a character plays in a season).
- Automatic pages for the directory, each type and each entry (block templates you can change in the Site Editor); filters for a Query Loop that reload the results (Interactivity API); blocks for fields, related entries, small tables, maps, lists, joining, a claim button and a member's listings; any Paragraph, Heading, Button or Image can show a field (block bindings).
- Addresses looked up with Photon (from your server, while editing), maps with Leaflet, shown after the visitor's click on "Show the map" by default (or at once, a setting).
- **Members**: people register with WordPress's own sign-up and ask to join with the Join the directory block; you approve. Members add entries (published after your review) or claim existing ones; their changes to published entries wait for review, field by field. FluentCRM tags can decide who may join, claim, edit or be featured (optional).
- **Sponsors**: listing is free; a member can ask for the sponsor status of an entry (featured, shown first in every list) and pays after your approval, for a set period. Featured entries come first in an order you choose.
- Import and export of a whole directory as JSON; a REST API (field values are registered post meta; each entry's links are in its `/wp/v2/flotille_mani_entry` response as `flotille_manifest_links`).

**Pixel Wall** (switched on in Flotille Manifest, Settings; needs the Directory):

- A Pixel Wall block: sponsor logos on a grid. Members who own a published entry choose a free area with the mouse, a finger or the keyboard (grid, minimum size, spacing buffer, price per pixel) and send a request for that entry; no form. Logo, name and link come from the entry (fields chosen in the settings).
- You approve a request, the member pays, and the logo is live for the period; a wall area includes the sponsor status. Unpaid approvals expire and free their area. Placements follow their WordPress status (published, pending = reserved, scheduled = coming soon, draft = off the wall), with an end date.
- A Sponsor List block designed with blocks (logo, name, categories, date, price paid), ordered and grouped as you choose.

**Payments**: the sponsor status at a price you set; a wall area at pixels × price per pixel, minus the sponsor price when the entry is already a paid sponsor (never below 0). The member pays after your approval, through FluentCart (free; Stripe, PayPal or offline), with the payment link sent by e-mail and shown in their My directory listings block; or you mark a payment arranged outside the site as paid. A set period (12 months by default), renewed by a new request. Details: [Sponsors and payments](docs/directory/user/sponsors-and-payments.md).

**Both**: one settings screen (Flotille Manifest, Settings: General, Directory and Pixel Wall tabs), privacy policy text, personal data export and erase, data kept on uninstall unless chosen, updates from GitHub releases. A release that needs a newer WordPress or PHP than the site has is not installed: WordPress refuses it where it checks, and the plugin's updater refuses the download in every other case.

**Deleting a site of a network**: when a network administrator deletes a site for good (Network Admin, Sites), WordPress drops that site's own tables, and the plugin adds its two tables of that site to them (`wpmu_drop_tables`). The plugin is usually activated site by site, and this only works when it is loaded in the request that deletes the site, which runs in the network admin: the plugin must be active for the whole network or on the main site. Otherwise the two tables stay in the database, and the claims table holds account IDs and notes. Then drop them by hand after deleting the site: `{prefix}<site ID>_flotille_manifest_relations` and `{prefix}<site ID>_flotille_manifest_claims` (for example `wp_5_flotille_manifest_claims` for site 5), with your database tool or `wp db query "DROP TABLE IF EXISTS <table>"`. Or activate the plugin on the main site before you delete the site.

Documentation: [index](docs/README.md), [Directory](docs/directory/README.md), [Pixel Wall](docs/wall/README.md). The examples in these pages use characters and places from the Outlander television series and the novels by Diana Gabaldon. They are examples only: Flotille Manifest is not affiliated with or endorsed by the author, Starz or Sony Pictures Television.

## Data model

Every name is prefixed `flotille_manifest` (`flotille-manifest` for blocks, handles, classes and the REST namespace), except the post types, which WordPress limits to 20 characters.

| Kind | Name |
|---|---|
| Post types | `flotille_mani_entry` (directory entry), `flotille_mani_spot` (wall placement), `flotille_mani_req` (wall request) |
| Taxonomies | `flotille_manifest_type`, `flotille_manifest_tag`, `flotille_manifest_wall_cat` |
| Post meta | `flotille_manifest_<type>_<field>` (field values, public), `flotille_manifest_pending_changes`, `_flotille_manifest_level`, `_flotille_manifest_featured_order`, `_flotille_manifest_sponsor_until`, `_flotille_manifest_sponsor_pay`, `_flotille_manifest_sponsor_paid` (one per paid request), `_flotille_manifest_sponsor_reminded` (entries); `_flotille_manifest_wall_<key>` (placements and requests: area, entry, member, amount, pay-by date, order, paying order) |
| Tables (each site) | `{prefix}flotille_manifest_relations` (links), `{prefix}flotille_manifest_claims` (claims; requests to join, method `join`; sponsor requests, method `sponsor`): the only custom tables |
| Options (each site) | `flotille_manifest_settings` (parts, delete data on uninstall), `flotille_manifest_schema`, `flotille_manifest_directory`, `flotille_manifest_wall`, `flotille_manifest_db_version`, `flotille_manifest_caps_version`, `flotille_manifest_unmatched` (payments that matched no waiting request), `flotille_manifest_facets_changed` (change stamp of the facet index) |
| Network option | `flotille_manifest_network` (delete data on every site; only when activated for the whole network) |
| Role | `flotille_manifest_member` (Directory Member: adds entries, edits their own; the type and tags of a published entry stay as reviewed, no Quick Edit or Bulk Edit) |
| Cron | `flotille_manifest_daily` (unpaid approvals expire, paid periods end, "ends soon" e-mails) |
| Blocks | `flotille-manifest/<name>`: Directory `list`, `list-map`, `filters`, `entry-card`, `map`, `related`, `fields`, `repeater`, `claim`, `my-listings`, `join`; Pixel Wall `pixel-wall`, `pixel-wall-sponsors`, `pixel-wall-sponsor-template`, `-sponsor-group-title`, `-sponsor-logo`, `-sponsor-name`, `-sponsor-categories`, `-sponsor-date`, `-sponsor-price` |
| REST | `flotille-manifest/v1`: settings (`/settings`, `/directory-settings`, `/wall-settings`, `/network-settings`), members (`/join`, `/claims`, `/sponsor-requests`, `/wall/requests`), and the Directory's editor routes |
| Payments | FluentCart custom items: item ID 9 100 000 000 + request ID (wall), 9 200 000 000 + claims row ID (sponsor); no product needed |
| Other | Binding source `flotille-manifest/field`, Query Loop variation `flotille-manifest/query`, templates `flotille-manifest//single-flotille_mani_entry` and co, site transient `flotille_manifest_release` (updates), transient `flotille_manifest_facets` (the facet index: which entries have which filter values) |

Details: [Directory data model](docs/directory/developer/data-model.md), [Pixel Wall data model](docs/wall/developer/data-model.md).

## Privacy

Directory content is public, every field value included (REST): do not store private information in directory fields. Kept about people: members' requests to join, claims, sponsor requests and wall requests (account, note, decision, amount due, FluentCart order number), and their edits waiting for review. WordPress's personal data export and erase tools cover them; each part adds a paragraph to the privacy policy guide. Payments go through FluentCart, which keeps its own order records. Placements hold what you publish (name, link, logo) and private notes. The plugin sets no cookie; the wall keeps the chosen view, and "Remember for this site" next to "Show the map" the visitor's choice to see maps at once, in the visitor's browser (local storage).

## Outside services

- **Photon** (`photon.komoot.io`, or your own server): address search and look-up, from your server, only while entries are edited, saved or imported. Sent: the address typed, the site's language (two letters) and, as the request's User-Agent, the plugin's name and version with the site's web address. The suggested privacy policy text says so.
- **OpenStreetMap** (`openstreetmap.org`): the embedded map of an entry when no CARTO key or tile server is set, loaded by the visitor's browser; by default only after the visitor's click on "Show the map" (setting Maps).
- **CARTO** (`basemaps.cartocdn.com`), or **your own tile server**: map tiles, only when you enter a key or a tile address, loaded by the visitor's browser; by default only after the visitor's click on "Show the map".
- **Payments**: the plugin itself sends nothing to a payment service. With FluentCart, members pay at FluentCart's checkout, through the gateway the site chooses there (Stripe, PayPal or offline); see FluentCart's own documentation and terms.
- **GitHub** (`api.github.com` and its download host): the server checks the plugin's releases for updates, about twice a day, and downloads a release when you update. No site or visitor data is sent.

## Development

The blocks and the admin screens are built with `@wordpress/scripts` (`src/` into `build/`, committed: the release zip ships it as built and tested). The blocks build also writes `build/blocks/blocks-manifest.php` (`--blocks-manifest`), which registers every block in one call (`wp_register_block_types_from_metadata_collection()`): a new block is a new folder in `src/blocks/`, nothing to add in PHP. Block icons come from `@wordpress/icons`, menu icons are core icon names (`core/<name>`, `wp-includes/assets/icon-library-manifest.php`). **Front-end behavior uses the Interactivity API**, never plain DOM scripts or jQuery: a block declares `"supports": { "interactivity": true }` and `"viewScriptModule": "file:./view.js"`, its PHP render writes the `data-wp-*` directives and the translated texts, and `view.js` holds a store (`@wordpress/interactivity`); `--experimental-modules` (last on the build line) builds it. The Pixel Wall, the maps, the directory filters and the claim block show each part. DataForm (`@wordpress/dataviews/wp`) is bundled: WordPress does not provide it.

```
npm install
npm run format
npm run build          # blocks, settings screen, Directory screens, Pixel Wall editor panel, Leaflet and DataViews styles
npm run lint:js
npm run lint:style
```

After every build, `bin/third-party-notices.js` writes `build/third-party-notices.txt`: the npm packages whose code webpack put into the built files (`webpack.config.js` adds that list to wp-scripts' own configuration), each with its version, license and license text.

PHP checks (`composer install` brings the tools):

```
vendor/bin/phpcs --standard=phpcs.xml.dist
vendor/bin/phpstan analyse -c phpstan.neon.dist
bash bin/install-wp-tests.sh /tmp/wp-tests      # the newest WordPress release and its test library (WP_BUILD=nightly: the nightly); DB_NAME, DB_USER, DB_PASSWORD, DB_HOST
export WP_TESTS_DIR=/tmp/wp-tests/develop/tests/phpunit WP_TESTS_CONFIG_FILE_PATH=/tmp/wp-tests/wp-tests-config.php
vendor/bin/phpunit                              # multisite
vendor/bin/phpunit -c phpunit-single.xml.dist   # single site
```

PHPUnit runs on its own test database, never on a site's data; FluentCart is not needed there (the tests call its hooks with stand-in orders).

**Browser tests.** The Playwright tests in `tests/e2e/` are not run on GitHub, and nothing in this repository installs or configures Playwright. To run them you need `@playwright/test` and `@axe-core/playwright` installed yourself; a Playwright configuration of your own (`testDir` this folder, `baseURL` the main site's address, and the stored login of a network administrator); and WP-CLI (`wp`) on the same machine, working on that network. The tests read one environment variable, `E2E_WP_PATH` (the WordPress folder; without it WP-CLI finds WordPress from the folder the tests run in). They expect a WordPress multisite used for tests, never a live one: a subdirectory network in English with a site at the path `/manifest` where Flotille Manifest is active. On that site they create and delete their own accounts, entry types, entries, pages, wall placements and requests, and put back the plugin's settings and the directory's types and fields. The map tests answer the map services' addresses themselves: no map service is contacted.

**Translations.** `languages/flotille-manifest.pot` is the template translators start from, made with WP-CLI from the PHP files and the built scripts. Refresh it after `npm run build` when texts have changed, from the plugin's folder:

```
wp i18n make-pot . languages/flotille-manifest.pot --exclude=node_modules,vendor,tests,src,bin,stubs,dist --headers='{"Report-Msgid-Bugs-To":"https://github.com/webpresencecare/flotille-manifest/issues"}'
```

**On GitHub** (`.github/workflows/ci.yml`, every push to `main` and every pull request): php -l on PHP 8.4, 8.5 and 8.6, PHPCS, PHPStan (PHP 8.4), JavaScript and style lint with a fresh build equal to the committed `build/`, PHPUnit multisite and single site on PHP 8.4, 8.5 and 8.6, each against the newest WordPress release and the nightly (`bin/install-wp-tests.sh`). Playwright stays local (it needs a running network). Wait for the green tick on the commit before tagging a release: a tag `vX.Y.Z` builds `<slug>.zip` (`bin/build-zip.sh`) and publishes the release.

## Security

Please report vulnerabilities privately, never in a public issue: see [SECURITY.md](SECURITY.md).

## Contributing

Reviews, tests and issues are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md).

## License

GPL-2.0-or-later. The built scripts contain code of npm packages under their own licenses (most of them MIT): `build/third-party-notices.txt`, also in the release zip, names each one with its version and its license text. Leaflet's stylesheet and marker images are copied into `build/leaflet/`, with its license beside them.
