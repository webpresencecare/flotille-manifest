# Maps and addresses

## The address field

Give a type a field of type **Address** (a Place's *Location*, a company's *Headquarters*). In the editor it offers two
ways to fill it:

- **Search for an address**: type at least three letters ("Edinburgh", "10 Downing Street") and pick one of the
  suggestions. The address is stored with its parts (street, city, postcode, state, country) and its position on the
  map.
- **…or paste the address**: type or paste the full line; when you save the entry, the plugin looks it up and adds the
  parts and the position it finds, keeping your line as typed.

A field marked **Filter** offers the addresses' **countries** as a facet.

On the site, the address is shown as one line (block **Directory fields**), and parts of it can be shown separately
through a block binding (`"part": "city"`, see [Pages, blocks and templates](blocks-and-templates.md)).

### Where the suggestions come from

Suggestions and look-ups come from [Photon](https://photon.komoot.io), a free geocoding service built on
OpenStreetMap data. Your server asks Photon (never the visitor's browser), only while someone edits an entry or when an
entry with a pasted address is saved, and keeps each answer for a while so the same search is not sent twice. Each
request carries the address typed, the site's language and, as its User-Agent, the plugin's name and version with your
site's web address.

Photon's public service is meant for light use. For a large directory or frequent imports, run your own Photon server and
enter its address under **Flotille Manifest → Settings** (Directory tab), **Geocoding → Photon endpoint URL**. An address
on your own network (`http://localhost:2322`, a private IP) is refused by WordPress's safe requests unless a developer
allows it with the `http_request_host_is_external` filter.

## Maps

### One entry: Directory map

The **Directory map** block (already in the plugin's entry template) shows the entry's address on a map. In its
settings: which address field (the type's first one by default), height, zoom, and the "View larger map" link to
OpenStreetMap.

### Every entry: Directory entries map

The **Directory entries map** block shows one map with a pin for every entry that has a position, for the whole
directory, some types or a group. Each pin opens the entry's title as a link. Entries without a geocoded address are
simply not on the map.

### When maps load: after a click, or at once

**Flotille Manifest → Settings** (Directory tab), **Maps → Maps**:

- **Load after a click** (the default): in place of a map, visitors see a box that says where the map comes from
  ("Showing the map loads its pictures from CARTO.") and a **Show the map** button. Nothing is loaded from the map
  service before the click, so a visitor who does not want the map never connects to it. A **Remember for this site**
  box next to the button keeps the choice in the visitor's browser (its local storage, no cookie): on their next visits
  the maps of this site show at once. The **Directory entries map** block keeps its list of entries until the visitor
  shows the map. Without JavaScript the button is not shown, and the "View larger map" link still opens the map on
  OpenStreetMap.
- **Load at once**: the maps load with the page (the behavior of versions before 0.3.0). Every visitor of a page with a
  map connects to the map service: say so in your privacy policy, and ask for consent where your law requires it.

The name in the box is CARTO for the built-in tiles, OpenStreetMap for the plain map shown without tiles, and the tile
server's host name for a custom tile layer URL. Developers can change it with the `flotille_manifest_map_provider`
filter.

### Interactive maps: a (free) CARTO key, or your own tiles

The plugin draws interactive maps with [Leaflet](https://leafletjs.com) (included in the plugin) and map tiles from
[CARTO](https://carto.com/basemaps/), which requires an API key, free and issued immediately at
[carto.com/basemaps/apikey](https://carto.com/basemaps/apikey) (the **Request a free key** link next to the field). Enter
it under **Flotille Manifest → Settings** (Directory tab), **Maps → CARTO API key**.

The same card has two optional settings for another tile server (a self-hosted one, or a provider of your choice):

- **Custom tile layer URL**: a tile URL template such as `https://tiles.example.com/{z}/{x}/{y}.png` (https only). It
  replaces CARTO entirely: the CARTO key is not sent to it, and maps become interactive without a CARTO key.
- **Custom attribution**: the plain-text credit your tile server requires, shown on the maps instead of the
  OpenStreetMap / CARTO credit.

Without a CARTO key or a custom tile layer URL:

- the **Directory map** block shows OpenStreetMap's own embedded map (an `<iframe>` from openstreetmap.org), which works
  without any key;
- the **Directory entries map** block shows the list of entries as links instead of a map.

You never get a broken or watermarked map. Developers can also set the tile URL and attribution in code with the
`flotille_manifest_map_tile_url` and `flotille_manifest_map_tile_attribution` filters, see [Hooks](../developer/hooks.md).

## Outside services, in short

| Service | When | From |
|---|---|---|
| Photon (photon.komoot.io, or your own) | Address search in the editor; saving an entry with a pasted address; importing entries with addresses | Your server |
| OpenStreetMap embed (openstreetmap.org) | A visitor shows an entry map without a CARTO key (at once with "Load at once") | The visitor's browser |
| CARTO tiles (basemaps.cartocdn.com) | A visitor shows an interactive map (a CARTO key is set; at once with "Load at once") | The visitor's browser |
| Your custom tile server | A visitor shows an interactive map (a custom tile layer URL is set; at once with "Load at once") | The visitor's browser |

Mention the map services in your privacy policy if your pages show maps: the visitor's browser connects to them when
the map is shown. With **Load after a click** (the default), that happens only after the visitor's click on **Show the
map**.
