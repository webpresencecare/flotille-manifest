# Security

## Reporting a vulnerability

**Please do not report security issues in public GitHub issues, pull requests, discussions or support forums.**

Report a vulnerability privately through GitHub: [Report a vulnerability](https://github.com/webpresencecare/flotille-manifest/security/advisories/new) (the Security tab of this repository). Only I can read it. I reply as soon as I can and publish a fix before the problem is made public.

Soon, Flotille Manifest will also take part in Patchstack's vulnerability disclosure program; this page will then link it.

## What happens next

1. I confirm that I received your report, and we discuss it in the private advisory.
2. I fix a valid report within 30 days and tell you when the fixed version is released.
3. I publish the advisory after the fix is released, with a CVE where it applies, and credit you if you wish.

## Supported versions

Only the latest release receives security fixes. Updates come from this repository's GitHub releases; the plugin checks each package against the sha256 digest GitHub publishes before installing it.

## Scope

In scope: the code in this repository, as released. Out of scope: WordPress core, FluentCart, FluentCRM and other third-party plugins and themes, the payment gateways, and the map and address services (Photon, OpenStreetMap, CARTO, your own tile or Photon server): report to their maintainers. Also out of scope: issues that need an administrator account of the site to exploit against their own site, unless they cross a boundary they should not (another site of a network, or the network itself).

## Release checklist

Before tagging a release, go through every point for the code that changed since the last release. Tick it, or write "not relevant" next to it. Every way in (REST routes, admin screens and their form actions, the payment link) checks its own rights; a new route or action gets a PHPUnit test that calls it as a visitor and as a user without the right.

### Access control

1. [ ] **Who the user is** comes only from WordPress (`get_current_user_id()`), never from a cookie, header or parameter of the request (no `X-Forwarded-For`, no "previous user" cookie).
2. [ ] **No route without a real check**: every REST route has a `permission_callback` that checks a capability or ownership; a public one has its reason and shows nothing private; no `wp_ajax_nopriv_`; a nonce is never the only check.
3. [ ] **Post types and IDs from the request** (`post_type`, `include`, `post_id`, entry, request or claim IDs) are checked: the type is one the route serves, the post is readable by this user, the request belongs to this member.
4. [ ] **Drafts, private and future posts** never listed or counted for people who may not read them (`'perm' => 'readable'`, or a capability check per post).
5. [ ] **Password-protected posts**: no content, excerpt or rendered blocks without `post_password_required()`.
6. [ ] **No shared cache across users**: nothing cached while a privileged user is logged in and served to visitors; pages with a visitor's own data are not cached (`nocache_headers()`, and the cache plugin's own call).
7. [ ] **Network actions** (plugins, themes, users, network options, other sites) need network capabilities, not `manage_options`; `switch_to_blog()` only to a site where the user has the rights.
8. [ ] **Roles and capabilities** never changed from a request (no `add_user_to_blog()`, `add_cap()` or user meta written for the asking user without a check); joining gives the member role only after an administrator's approval or the automatic approval rule the owner set.
9. [ ] **Amounts** always come from the server (the price stored at approval), never from the browser.

### Files and requests

10. [ ] **No PHP file does work when called directly**: every file starts with the `ABSPATH` guard; none loads `wp-load.php`.
11. [ ] **No protection by `.htaccess`** (many servers ignore it): private files outside the web root, served only after a check of the user's rights; no guessable names in uploads.
12. [ ] **Requests to other servers** only through `wp_safe_remote_*()`, never to an address from a request or a block attribute without the owner's setting; the answer is never sent back as it came.
13. [ ] **TLS checks on**: no `sslverify => false`, no `CURLOPT_SSL_VERIFYPEER` off.
14. [ ] **Secrets** (keys, tokens) never in JavaScript, REST answers, logs or URLs, except a key made to be public (a map tile key in the tile address); compared with `hash_equals()`; one-time tokens expire and work once.
15. [ ] **Redirects** with `wp_safe_redirect()`.
16. [ ] **Output escaped**: block attributes, meta, field values, remote content through `esc_*()` or `wp_kses*()`.

### Loading and performance

17. [ ] **Nothing too early**: no `current_user_can()`, `wp_get_current_user()` or `is_user_logged_in()` in filters that can run before `plugins_loaded`; translations from `init`.
18. [ ] **No work on every request**: no writes, remote calls or upgrades while plugins load; no sessions or cookies for visitors; assets only where they are used.
19. [ ] **No unbounded growth**: logs and tables have a retention; large options are not autoloaded.
20. [ ] **Cron**: the `cron_schedules` filter adds to the list, never replaces it; jobs run on every site that needs them.
21. [ ] **No `wp_cache_flush()`** (it empties the whole network's cache): delete the plugin's own keys.

### PHP and standards

22. [ ] **PHP 8.4, 8.5 and 8.6 clean**: no implicitly nullable parameters (`Type $x = null`), no dynamic properties, nothing deprecated.
23. [ ] **No call home**: no telemetry; every outside request on the owner's opt-in or needed by a feature the owner uses, listed in the README (Outside services).
24. [ ] **Personal data**: a retention for what is kept (requests, claims, notes, emails), and the privacy exporter and eraser cover it.

### Checks on the release build

- [ ] Every PHPUnit test passes, multisite and single site (`vendor/bin/phpunit`, `vendor/bin/phpunit -c phpunit-single.xml.dist`).
- [ ] **Plugin Check** on the unpacked release zip (`bin/build-zip.sh`, then `wp plugin check flotille-manifest` with the Plugin Check plugin): no error; each warning fixed or explained.
- [ ] **Attack surface review** of the unpacked release zip: every new route, superglobal, remote request, file write and SQL query is one you expected.
