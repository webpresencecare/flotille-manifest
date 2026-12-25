# Joining the directory

People who want to add their own entry, or manage one already listed, first join the directory. Joining has three steps:
an account, a request, your approval.

## 1. An account

Flotille Manifest uses WordPress's own sign-up. Turn it on once:

- **On a network (multisite)**: Network Admin → Settings → **Allow new registrations**: *User accounts may be registered*.
  People sign up on the network's sign-up page.
- **On a single site**: Settings → General → **Membership**: *Anyone can register*.

An account alone gives no access to the directory: it only lets the person sign in and ask to join.

## 2. The request: the Join the directory block

Put the **Join the directory** block (`flotille-manifest/join`) on a page, for example "Join the directory". It shows
each visitor what applies to them:

| Visitor | What the block shows |
|---|---|
| Not signed in | "Sign in or register to join the directory", or only **Sign in** when registration is closed. |
| Signed in, not a member | An optional note for you and an **Ask to join** button. The request is sent without leaving the page. |
| Request sent | "Your request to join is waiting for review." |
| Joining switched off | "This directory does not take new members at the moment." |
| Member | **Add your entry** and **Your entries**, and a line about claiming an entry already listed. |

The heading and the button label can be changed in the block's settings.

Joining follows the claims switch: **Flotille Manifest → Settings** (Directory tab), **Ownership & claims**, *Let members claim & manage
listings*. Off, nobody can ask to join.

## 3. Your approval

Requests appear on **Flotille Manifest → Claims & edits**, under **Requests to join**, with the person, the date and their note.
**Approve** makes them a Directory Member of this site (on a network, they are added to the site with that role).
**Reject** asks for an optional reason, sent to them.

With **Approval** set to *Automatic when the account is entitled*, requests from entitled people are approved at once,
as claims are: entitled means holding one of the claim tags (see
[Claims and members](claims-and-members.md#who-may-claim-fluentcrm-tags)). Automatic approval needs the FluentCRM
integration with at least one such tag; without one, every request waits for review.

E-mails follow the claim e-mail settings: you get one for each new request, the person gets one when you approve or
reject it.

## What members can do

- **Add entries**: **Flotille Manifest → Add entry** in their simplified admin. A new entry is sent for review
  (pending): it is published when you publish it. You get an e-mail when a member submits a new entry, and pending
  entries are counted under **Flotille Manifest → Submissions**.
- **Claim entries already listed**: the **Claim this listing** button on an entry (see
  [Claims and members](claims-and-members.md)).
- **Edit their own entries**: changes to a published entry wait for your review, field by field.
