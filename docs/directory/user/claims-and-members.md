# Claims and members

A business, a band or a person listed in your directory may want to keep their own entry up to date. Flotille Manifest lets
them **claim** it: once you approve, they become its manager and can edit it from a simplified admin, while every change
they make to its text and fields waits for your review before it goes live.

People who are not members yet can also ask to join first and add entries of their own: see
[Joining the directory](joining.md).

## Turn it on

1. **Flotille Manifest → Settings** (Directory tab) (Directory tab of Flotille Manifest → Settings), **Ownership & claims**: tick **Let members claim & manage listings** (the master switch).
2. **Directory owner (main user)**: the account that entered or imported the directory data. Entries still authored by
   this account count as unclaimed. (Entries authored by any other account count as already managed by that account.)
3. **Approval**: *Manual* (every claim waits for review) or *Automatic when the account is entitled* (see
   [FluentCRM](#who-may-claim-fluentcrm-tags) below). *Automatic* can only be chosen with the FluentCRM integration on and
   at least one tag a contact needs to claim: without a tag, any signed-in account (on a network, any account of the
   network) would become a member and take over listings without review. A saved *Automatic* without a tag acts as
   *Manual*.
4. **Flotille Manifest → Types & Fields**, for each type that may be claimed: **Edit** → **Members can claim & manage these
   entries**.

The **Claim this listing** block is already in the plugin's entry template; it shows nothing on types that cannot be
claimed.

## What a visitor sees

On an entry of a claimable type, the claim block shows, depending on who looks:

| Visitor | Sees |
|---|---|
| Not signed in | "Sign in or register to claim this listing" ("register" only when the site accepts registrations). |
| Signed in, entry unclaimed | A **Claim this listing** button. |
| Their claim is waiting | "Your claim for this listing is awaiting review." |
| They manage the entry | "You manage this listing.", an **Edit listing** link and **Release this listing**. |

Only published entries can be claimed. An entry already managed by someone else cannot be claimed again.

Optionally (**Show "This entry is managed by…" on a listing**), every entry shows who manages it, as plain text or linked to
that person's author archive; tick **Also show it for listings not yet claimed** to show the directory owner on
unclaimed ones.

## Reviewing claims

Claims arrive on **Flotille Manifest → Claims & edits** (with a count in the menu). For each one: the entry, who asked, when, and
their note.

- **Approve**: the person becomes the entry's author, gets the **Directory Member** role on this site (added to the
  site if needed), and an e-mail with links to edit and view their listing.
- **Reject**, with an optional reason that is e-mailed to them.

People who can review: administrators and editors (the right to edit other people's directory entries).

## What a member can do

A Directory Member signs in to a simplified admin: only the directory entries they manage, the media library and their
profile; the other menus, the admin-bar shortcuts and "Add New" are hidden.

In the editor of their own published entry:

- **Title, description and fields marked "Member-editable"** (see [Types and fields](types-and-fields.md)): their changes
  are not published; they are kept as a pending edit. Fields not marked member-editable cannot be changed.
- **Relationships**: their changes to the entry's links (adding, removing, reordering, edge attributes) are kept for
  review too. The panel shows their proposed list with "Your changes to this list wait for review." A list of links
  in both directions (same label on both sides) is proposed and reviewed as one.
- **Featured image and tags** are saved at once, without review.
- The entry's status, address (slug) and date stay as they are. WordPress labels the save button **Submit for Review**
  for anyone who cannot publish: for a member's published entry, this saves their changes for review and the entry stays
  published.

The member can **Release** the listing (from the claim block): they stop managing it, and it becomes unclaimed.

The **My directory listings** block, placed on an account page, shows a signed-in member the listings they manage (with
"changes awaiting review" when there are some), their claims still waiting, each listing's sponsor status with a
**Become a sponsor** button and, once approved, the amount due and a **Pay now** link, and their Pixel Wall areas. See
[Sponsors and payments](sponsors-and-payments.md).

## Sponsor requests

Members ask for the **sponsor status** of one of their published entries (Become a sponsor, in the My directory
listings block). Sponsor requests arrive on **Flotille Manifest → Claims & edits** too, in their own table:

- **Approve**: the amount due is the sponsor price; the member gets the payment link by e-mail and in the block, and
  has the days to pay set in the settings. Nothing due: the entry is a sponsor at once.
- **Reject**, with an optional reason.
- **Mark as paid** (an approved request, administrators only): for a payment arranged outside FluentCart, or when
  FluentCart is not used.

A sponsor can renew from a week before the end of the period ("Renew the sponsor status" in My listings); the new
period starts at the end of the current one.

A paid sponsor is a **featured entry** until the end of the period. Details and prices:
[Sponsors and payments](sponsors-and-payments.md).

## Reviewing edits

Pending edits appear on **Flotille Manifest → Claims & edits**, below the claims: for each entry, every changed field with its
current and proposed value (a relationship as the list of linked entries, with their attributes). **Apply changes** publishes them; **Discard** throws them away. A member who edits
again before you review adds to the same pending edit.

## Who may claim: FluentCRM tags

If FluentCRM is active, **Integration with FluentCRM** decides who may claim and edit, by contact tags:

- **Tag(s) a contact needs to claim**: without one of them, the claim button is refused. Empty: anyone signed in.
- **Tag(s) a contact needs to edit**: an owner without one of them cannot edit their entry. Empty: every owner can.
  When approving a claim, the reviewer sees one checkbox per edit tag (ticked by default) to add it to the new owner's
  FluentCRM contact; nothing is added automatically.
- **Featured tags**: when a claimant with one of them is approved, the entry becomes a **featured entry**: it is shown
  first in directory lists (see [Pages, blocks and templates](blocks-and-templates.md#featured-entries-first)).

A typical setup: a FluentCommunity space applies a tag through a FluentCRM automation, and that tag allows claiming.
Paid sponsorship does not need FluentCRM: it is built in (see [Sponsors and payments](sponsors-and-payments.md)).

## E-mails

Under **Notification emails**:

- **Email the member when their claim is approved or rejected** (on by default).
- **Email reviewers when a new claim comes in** (off by default), to the **Reviewer address(es)** you enter, or to everyone
  who can review claims.

Developers can change every message, or turn all e-mails off and send them from FluentCRM automations instead, with the
`flotille_manifest_notification_email` and `flotille_manifest_send_notifications` filters and the `flotille_manifest_claim_*` actions
(see [Hooks](../developer/hooks.md)). Members also get e-mails about their sponsor requests: approval with the
payment link, payment received, approval expired, and a week before their sponsorship ends.
