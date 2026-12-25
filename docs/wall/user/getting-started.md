# Getting started

## 1. Install

The Pixel Wall is one of the two parts of Flotille Manifest. Download `flotille-manifest.zip` from the plugin's
[latest release](https://github.com/webpresencecare/flotille-manifest/releases/latest), then **Plugins → Add Plugin →
Upload Plugin**, choose the zip and activate it. On a network, activate it on each site that needs it, or for the whole
network.

You need WordPress 7.2 or later, PHP 8.4 or later and a block theme. The Pixel Wall needs the **Directory** part on
the same site: requests come from members' directory entries. To take payments online, add
[FluentCart](https://wordpress.org/plugins/fluent-cart/) (the free version is enough); without it, you mark requests
paid by hand.

The Pixel Wall is off at first: open **Flotille Manifest → Settings**, turn on **Pixel Wall** in the General tab and
save. The **Flotille Manifest** menu gains **Pixel Wall** (the overview), **Wall placements**, **Wall requests** and **Wall categories**, after the Directory's items. Only administrators see them.

## 2. Settings

Open **Flotille Manifest → Settings** (Pixel Wall tab) (the Pixel Wall tab of Flotille Manifest, Settings) and set at least:

- the **wall size**: up to 1000 px wide (so one pixel of the wall stays one pixel on a computer screen) and up to
  5000 px tall;
- the **grid step** (areas snap to it), the **spacing buffer** kept free around each logo, and the **minimum size** of
  an area;
- a **price per pixel** (0 = free: approved areas go live at once); amounts use FluentCart's store currency;
- the **Logo** and **Logo links to** taken from the sponsor's directory entry, and the **Page to join the directory**.

The sponsor price, the period and the days to pay are in the **Directory** tab (Sponsors and payments).

Every setting is explained in [Settings, privacy and data](settings-privacy-and-data.md).

## 3. Members

Members ask for an area from the wall itself; there is no form. Set up joining first (registration, the Join the
directory block, approval): see [Joining the directory](../../directory/user/joining.md). A member who owns a published
entry can choose an area. Details in [Members' requests](member-requests.md).

## 4. Categories (optional)

Under **Flotille Manifest → Wall categories**, add the categories of your sponsors (Shops, Agencies, Community…). They show in the
tips on the wall, on the sponsor card and in the sponsor list, which can be grouped by category.

## 5. The block

Edit a page and add the **Pixel Wall** block (inserter group "Flotille Manifest", or search "pixel wall"). Set it to **Wide**
or **Full** width in the toolbar so the wall gets room. It comes with a **Pixel Wall Sponsor List** inside: that is the
wall's "List" view (see [The sponsor list](sponsor-list.md)).

In the editor the wall shows as a placeholder; it is drawn on the page itself. Publish and open the page: members with
a published entry can now choose an area and send a request.

## 6. Your first sponsor

When a request comes in, open **Flotille Manifest → Wall requests**, check it and click **Approve**. A placement is created as
Pending Review (the area shows as reserved) with the entry's logo, name and link, and the member gets the payment link.
Once paid (or once you click **Mark as paid**), the logo is live for the period. See
[Requests and placements](requests-and-placements.md) and [Sponsors and payments](../../directory/user/sponsors-and-payments.md).

You can also add a placement by hand: **Flotille Manifest → Wall placements → Add New Placement**.
