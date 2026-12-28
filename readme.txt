=== Flotille Manifest - Directory and Pixel Wall ===
Contributors: patricia70
Tags: directory, listings, members, sponsors, maps
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 0.3.9
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A directory run by its members, with your own entry types, fields and links, and a pixel wall where sponsors place their logo.

== Description ==

Two parts in one plugin, each switched on or off per site (Flotille Manifest, Settings). Built on WordPress itself: entries and placements open in the block editor, pages are block templates and Query Loops, and the blocks take their look from your theme.

**Directory**

* Your own entry types, each with its own fields: text, rich text, numbers, dates as precise as you know them, select lists, countries, colours, ratings, pictures, galleries, addresses with a map position, small tables.
* Links between entries, with an order and attributes for each link (the role a character plays in a season).
* Automatic pages for the directory, each type and each entry; filters that reload the results; maps; blocks for fields, related entries and lists; any Paragraph, Heading, Button or Image can show a field.
* Members: people register, ask to join with the Join the directory block, and you approve. Members add entries (published after your review) or claim existing ones, and suggest changes that wait for your review. FluentCRM tags can decide who may join or claim (optional; free version).
* Sponsors: listing is free; members can ask for the sponsor status of their entry, which puts it first in every list for a set period, paid after your approval.
* Import and export of a whole directory.

**Pixel Wall** (needs the Directory)

* A wall of sponsor logos. Members who own a published entry choose a free area with the mouse, a finger or the keyboard, see its size and price, and send a request. No form: the logo, name and link come from their entry.
* You approve, the member pays, and the logo is live for the period. A wall area includes the sponsor status, and an entry that is already a sponsor pays the wall price minus the sponsor price.
* A Sponsor List block, designed with blocks.

**Payments**: with FluentCart (optional; free version), members pay online after your approval, with Stripe, PayPal or an offline method; the link comes by email and shows in their My directory listings block. Without FluentCart, you mark payments arranged with you as paid. Unpaid approvals expire after the number of days you set.

Source code, issues and build steps: https://github.com/webpresencecare/flotille-manifest

Security: please report vulnerabilities privately through GitHub: https://github.com/webpresencecare/flotille-manifest/security/advisories/new . Never in a public support thread.

== Privacy ==

Directory content is public, every field value included: do not store private information in directory fields. The plugin keeps members' requests to join, claims, sponsor requests and wall requests (their account, note, the decision, the amount due and the FluentCart order number) and their edits waiting for review. WordPress's personal data export and erase tools cover them, and the privacy policy guide (Settings, Privacy) has a paragraph for each part. Payments go through FluentCart, which keeps its own order records. The plugin sets no cookie; the wall keeps the chosen view in the visitor's browser. No tracking.

== External services ==

* Photon (photon.komoot.io, or your own Photon server): address search and look-up, from your server, only while directory entries are edited, saved or imported. Sent: the address typed, the site's language (two letters) and, as the request's User-Agent, the plugin's name and version with your site's web address. Terms: https://photon.komoot.io, data © OpenStreetMap contributors.
* OpenStreetMap (openstreetmap.org): the embedded map of an entry when no CARTO key or tile server is set, loaded by the visitor's browser. Terms: https://wiki.osmfoundation.org/wiki/Terms_of_Use
* CARTO (basemaps.cartocdn.com): map tiles, only when you enter a CARTO key, loaded by the visitor's browser. Terms: https://carto.com/legal/ . Or your own tile server, if you set one.
* Payments: the plugin itself sends nothing to a payment service. With FluentCart, members pay at FluentCart's checkout through the gateway the site sets up there (Stripe, PayPal or offline), under FluentCart's and the gateway's terms.
* GitHub (api.github.com and its download host): to check for updates, about twice a day, and to download one when you update. Sent: the repository's name and the plugin's name as User-Agent. No site or visitor data. Terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service, privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement

== Uninstall ==

Deleting the plugin keeps all its data unless "Delete data on uninstall" is on in Flotille Manifest, Settings (on a network activated for the whole network, the network's setting can cover every site). Then both parts' data goes, even a part switched off. Pictures stay in the Media Library, and FluentCart keeps its orders.

On a network, a site deleted for good in Network Admin takes the plugin's two tables of that site with it, when the plugin is active for the whole network or on the main site. Otherwise those two tables stay: the plugin's page on GitHub (Deleting a site of a network) says how to remove them.

== Changelog ==

= 0.3.9 =
* Ready for PHP 8.6: an internal constant has a new name, because PHP 8.6 reports the old one as deprecated. No change in behavior.

= 0.3.8 =
* Translations: a text that was one entry with two meanings ("Order": a purchase, and the sorting of a list) is now two entries for translators, and every hint for translators describes its own text. In French, the sorting setting of the two list blocks now reads "Ordre" instead of "Commande". No other change in behavior.

= 0.3.7 =
* French translation (fr_FR): every text of the plugin, in the release zip. No change in behavior.

= 0.3.6 =
* Privacy: the suggested privacy policy text now says that the address search (Photon) receives the address typed and the web address of the site. The list of external services says it too.
* Documentation: the example pages name the television series their examples come from; screen paths and a few outdated sentences are corrected.
* The release zip now holds a translations template (languages/flotille-manifest.pot) and build/third-party-notices.txt: the npm packages inside the built scripts, each with its version and license.
* No other change in behavior.

= 0.3.5 =
* Comments, docs and test data tidied. No change in behavior.

= 0.3.4 =
* Plugins screen: the automatic updates switch stays in sight while a release the site cannot run is on offer. With 0.3.3 the screen said that automatic updates were disabled; no such release is installed either way.
* Code: the browser tests read WordPress's folder from their settings.

= 0.3.3 =
* A release that needs a newer WordPress or PHP than the site has is not installed: WordPress refuses it where it checks, and the plugin's updater refuses the download in every other case. Each release now says which versions it needs.
* Built with the newest WordPress packages.

= 0.3.2 =
* Security hardening: the Pixel Wall's placement routes refuse people without access before WordPress reports what is wrong with their request (they got WordPress's "bad request" answer instead of "not allowed"; no data was shown).
* Privacy: on a network, a site deleted for good in Network Admin now takes the plugin's two tables of that site (links and claims, with account IDs and notes) with it. The plugin must be active for the whole network or on the main site when the site is deleted; otherwise the README says how to remove the two tables.
* A claim's note is limited to 1000 characters, like the note of a request to join.
* The plugin is checked on the newest WordPress release as well as on the next version.

= 0.3.1 =
* Code: translations load through WordPress's own loading (the plugin's Domain Path, WordPress 6.8 and later); the plugin no longer calls load_plugin_textdomain(). Nothing changes on sites.

= 0.3.0 =
* Maps load after a click by default. New setting Maps, "Load after a click" or "Load at once" (Directory settings, Maps card). With "Load after a click", the Directory map and Directory entries map blocks first show where the map comes from and a "Show the map" button: nothing is loaded from the map service (CARTO, OpenStreetMap or your own tile server) before the click. "Remember for this site" keeps the choice in the visitor's browser (local storage, no cookie). **Existing sites get "Load after a click" too**: choose "Load at once" to keep the maps as they were. The suggested privacy policy text follows the setting.
* Faster directory filters: the filter options and the entries a filter keeps come from a facet index built once and kept until an entry, its fields or its type change (or which fields are filters). Measured on 3,600 entries: a directory page with filters went from about 1.5 seconds and 7,200 database queries per view to under 25 ms and 7 queries; the first view after a change builds the index in about 0.2 seconds.
* Developers: filter `flotille_manifest_map_provider` (the service named next to "Show the map").

= 0.2.1 =
* Security: the Pixel Wall's placements (private notes and price paid included) can no longer be read by visitors through the REST API by writing the route in other letters (`/wp/v2/FLOTILLE_MANI_SPOT`): WordPress matches routes in any letter case, and the check now does too. The same for the check that keeps a member's published entry's type and tags.
* Security: the relationship editor no longer shows, links or accepts other people's draft, pending or private entries: only published entries and those the person may read. Links to entries hidden from them stay when they save the list (on a side that allows one link, the save is refused while such a link is there), and errors never name them.
* Approval "Automatic" now needs the FluentCRM integration with at least one tag a contact needs to claim. Without one, requests to join and claims wait for review (an existing "Automatic" setting without a rule acts as "Manual"), as any signed-in account, on a network any account of the network, would otherwise get in without review. The settings screen says so.
* Uninstall no longer empties the whole object cache once per site: entries and templates are deleted through WordPress, and only the removed terms' cached copies are cleared.

= 0.2.0 =
* Related directory entries block: Steps. A relationship that links a type to itself under one label can also list the entries its linked entries lead to, up to 3 steps, with a maximum number of entries.
* Editor: such a relationship is one field, whichever entry each link was made from (also for members' changes and their review).
* Links can be ordered on both entries, each with its own order; saving one no longer resets the other. The links table has one more column, added when the plugin is updated.
* REST API: `direction=both` on `/relations/<key>`; `flotille_manifest_links` has one item, `both`, for such a relationship; `reorderable` is gone (every list can be ordered). Export and import keep both orders.
* A list saved from a page opened earlier, or a member's change approved later, no longer removes links made since from another entry.
* A relationship whose linked entries are all unpublished no longer shows its heading.

= 0.1.1 =
* Notifications: the site name and the administration email address come from `get_bloginfo()`.
* Code: the generated script files (`*.asset.php`, `blocks-manifest.php`) stop when opened directly.

= 0.1.0 =
* First version: a directory run by its members (joining, entries, claims, sponsor status) and a pixel wall (areas requested by members), with payments through FluentCart or marked paid by hand.
