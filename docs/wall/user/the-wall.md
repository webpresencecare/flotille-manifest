# The wall

The **Pixel Wall** block draws the wall on the page: your sponsors' logos at their places, the reserved areas, and a
grid where visitors choose a free area.

## What is on the wall

- **Logos** of live sponsors, each a link to the sponsor's website (opened in a new tab, with the `rel` set in the
  settings, `nofollow sponsored noopener` by default). Hovering a logo shows a tip with the sponsor's name and
  categories. A sponsor without a website is shown without a link.
- **Reserved areas**, in the reserved colour with the label "Reserved": placements waiting for review, requests not yet
  approved, and (if you chose it in the settings) placements past their end date.
- **Not-yet-started areas**, labelled "Coming soon": placements scheduled for a later date.
- A label that does not fit its area is hidden; the area itself stays visible.

The wall never rearranges itself: each logo stays where it was placed. On a screen narrower than the wall, the whole
wall is shrunk to fit.

## Choosing an area

Only signed-in members who own at least one published directory entry can choose an area (see
[Members' requests](member-requests.md)). Everyone else sees the wall with a line inviting them to sign in, or to add
or claim their directory entry, linking to the page with the Join block when one is set in the settings.

Members choose a free area in one of three ways:

- **Mouse or pen**: drag a rectangle over an empty part of the wall.
- **Touch screen**: tap an empty spot to drop a box, then move it with a finger or resize it with the handle at its
  bottom-right corner. Swiping over the wall scrolls the page as usual.
- **Keyboard**: tab to the wall and press Enter (a box appears at the first free spot), use the arrow keys to move it
  and Shift + arrow keys to resize it, Enter again to send the request, Escape to cancel. The bar above the wall
  shows these keys while the wall has keyboard focus.

The area snaps to the grid, respects the minimum size, and cannot cross a logo, a reserved area or the spacing buffer
around them. The bar above the wall shows its size, position and estimated price (when a price per pixel is set):

**Send my request** sends it (a member who owns several entries first picks the entry it is for). **Copy
coordinates** copies the area as `x,y,width,height` (for example `700,420,200,120`).

The area turns into a reserved area straight away, for this member and for everyone else, and the member gets an email
once the request is reviewed.

## Views

Tabs above the wall switch between:

- **Whole wall**: the wall shrunk to fit the column (the default);
- **Actual size**: one wall pixel per screen pixel, scrolling sideways, only offered when the screen is narrower than
  the wall;
- **List**: the wall's [sponsor list](sponsor-list.md), only when the wall has one and there is at least one live
  sponsor.

The browser remembers the visitor's choice. When there is neither a list nor a narrow screen, no tabs are shown.

## On a phone

On a touch screen, tapping a logo opens a **sponsor card** at the bottom of the screen (logo, name, categories and a
**Visit website** button) instead of leaving the page at once. A tap on the empty wall, the × button or Escape closes
it. Hover tips are not shown on touch screens.

## When the Directory is off

Requests come from directory entries, so the wall needs the Directory part. With the Directory switched off, the wall
is shown for viewing only (logos, views, cards), and only administrators see a note saying why.

## Looks

The wall follows your block theme: buttons use the theme's button style, text its colours and fonts, the sponsor
card the page's background. The wall surface itself stays white with light grid lines, so logos
look the same on any theme; the grid and reserved colours are in the settings. The block supports Wide and Full width
and margins, and takes an additional CSS class in its Advanced panel.

The plugin is made for block themes. With a classic theme it might work but look plainer; see the readme's FAQ
"Does it work with my theme?" for a CSS example.
