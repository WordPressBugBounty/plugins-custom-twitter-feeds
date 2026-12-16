---
id: AgDR-0002
timestamp: 2026-12-11T12:38:36Z
agent: claude-code
model: claude-opus-5-5
session: session_01Fc5VabcZQ7EMxAeeDHucPM
trigger: user-prompt
status: executed
category: security
projects: [sb-common]
---

<!-- Source: ApexYard template · templates/agdr.md -->

# Temporary support login is read-only by allow-list

Numbered AgDR-0002: sb-common's AgDR-0001 is the shared OTP licence activation record in smash-ops, [projects/sb-common/docs/agdr/AgDR-0001-shared-otp-licence-activation.md](https://github.com/awesomemotive/smash-ops/blob/main/projects/sb-common/docs/agdr/AgDR-0001-shared-otp-licence-activation.md).

> In the context of the shared Temporary Login (Packages/Navigation/TempLogin.php, SMASH-2970), facing a support login that could still change the site through Smash Balloon actions a deny list missed, I decided to authorise a support user only for named reads (an AJAX allow-list, GET or HEAD pages and REST, owner-only grants) to achieve the read-only access the Support FAQ promises, accepting that some screens a support member can open do not fully work for them.

## Context

- The Support FAQ says a temporary support login "can NOT ... modify your WordPress website". The login exists so Smash Balloon support can look at a customer's settings, feeds and reports.
- A shared support user has the `sb_nav_support` role, whose only base capability is `read`. The released plugins' own support users (Instagram, Facebook, Reviews and Threads: `smash_<x>_support_role`, never a registered role) carry only that role name as a capability, so they have no base capability at all, not even `read`; their Support API tool page (`smash_<x>_tool`) checks that capability. On Smash Balloon screens and calls that are in scope, `TempLogin::caps()` grants `manage_options` and the family's own capabilities, so the plugin handlers' own capability checks pass. Whatever is in scope can therefore do anything the handler does.
- Before this decision, scope was "every family AJAX action, page and REST route except those matching a DENY regex". Each review round on sb-common#54 found writes the regex missed: `cff_events_sync_save`, `cff_events_sync_now`, `sbr_feed_saver_manager_update_api_key`, builder updates, duplicates, Threads `POST /threads-feed/v1/settings`. A new handler in any of 11 plugins is in scope by default under a deny list.
- Every nav copy (sb-common and sb-feed-framework, one per bundled plugin) hooks the same actions. A non-owner copy that grants or answers acts with its own, possibly older, rules.

## Options Considered

| Option | Pros | Cons |
|--------|------|------|
| Deny list (the previous model): everything family-prefixed except a DENY regex | Every screen works for support; no list to keep | Fails open: each new or missed write handler is a support-user write. Rejected: it kept leaking (see Context) |
| Allow-list of verified reads, everything else refused | Fails closed: a new handler is refused until someone reads it and adds it with a test; matches the FAQ | Screens whose reads are not on the list fail for support (customizer preview, some load-more lists); the list needs upkeep |
| No grant at all (base `read` only) | Simplest; nothing can write | Support sees nothing: the plugin screens check `manage_options`, so the login is useless |

## Decision

Chosen: **allow-list of verified reads**, because it is the only option that fails closed while still letting support see the screens. The rules, all in `TempLogin`:

1. **AJAX.** In scope only when the action is one of the 17 names in `TempLogin::ALLOW` (System Info; the released Instagram Support API tool; the Instagram, Facebook, X, YouTube and Reviews feed lists; the Instagram, Facebook and X feed locations; Social Wall's two feed lists; the Instagram, Facebook and X settings exports and the Reviews collection export; Feed Analytics top posts) or matches `^sb_settings_export_[a-z_-]+$` (the shared Settings page Export). Any other admin action gets a 403. A test fails if an allow-list entry reads like a write.
2. **Pages.** `admin.php` loads with GET or HEAD only, on family page slugs that do not match DENY. One POST is allowed: the released Support API tool page `smash_<x>_tool`, only when `_wpnonce` verifies for `<x>-api-check`, and the grant opens only inside that page's render callback, not in `admin_menu`, `admin_init`, `load-*`, `current_screen` or `admin_notices`.
3. **REST.** Routes in `threads-feed/` and `sb/analytics/` with GET or HEAD only (the request method, `_method` and `X-HTTP-Method-Override` are all checked, as `WP_REST_Server` reads them), plus three Feed Analytics POST reads: `sb/analytics/v1/report`, `reviews-report` and `export`. DENY still applies.
4. **Owner only.** Grants, REST grants and System Info answers come only from the nav copy that owns the nav (`NavManager::owner()`, highest VERSION).
5. **Frontend AJAX.** A logged-in support user viewing a feed calls `wp_ajax_<action>`, not `wp_ajax_nopriv_<action>`. An action gets neither the grant nor the 403 only when the raw `action` is a string equal to `sanitize_key()` of itself, carries a family prefix or is one of Facebook's two unprefixed visitor actions in `TempLogin::NOPRIV` (`get_meta`, `feed_locator`), and has a `wp_ajax_nopriv_<action>` hook. admin-ajax.php then runs the logged-in `wp_ajax_<action>` callback (a plugin may register a different callback there than on nopriv) on the user's base caps only: `read` for `sb_nav_support`, only the role capability for a released `smash_<x>_support_role` user. The clean-name rule stops `SBI_load_more_clicked` from borrowing `sbi_load_more_clicked`'s nopriv hook; the prefix rule and the named list refuse another plugin's public actions.
6. **Grant lifetime.** An allowed AJAX action is granted from its own `wp_ajax_<action>` hook and the grant ends at the first `shutdown` callback, so other plugins' shutdown handlers never see it. A page load carrying TikTok's connect return (`sbtt_con` and `sbtt_access_token`, which store a source on a GET) is out of scope and goes to Support. An expired support user is logged out with the expired-link text from the first `admin_menu` callback on every admin page, Support included.
7. **Support API tool.** Instagram, Facebook and Reviews keep their released Temporary Login backends (`NavManager::data()` `temp`: `sbi`, `cff`, `sbr`), so their support user can open its own `smash_<x>_tool`. On that page other plugins' `admin_notices` and `all_admin_notices` callbacks are removed for a support user, and on its POST (no grant in `admin_menu`, so no Social Feeds menu) the family's own top-level menus stay. The tool row is not moved into Social Feeds for other users (an editor a capability filter lets in).

### What is refused, and why

| Refused | Why |
|---------|-----|
| Customizer live previews (`*_feed_saver_manager_fly_preview`, `sbtt_feed_customizer_fly_preview`) | Not reads: Instagram's handler clears the feed cache (awesomemotive/instagram-feed, Instagram Free, `SBI_Feed_Saver_Manager.php:345-347`) and writes through `SBI_Feed_Saver`. The customizer opens; its preview does not refresh for support |
| Threads preview (`POST threads-feed/v1/preview`) | Writes transients: `ThreadsAdapter::getCachedBaseFeed()` sets `sbtf_preview_base_*` and `prewarmEnrichment()` sets per-post `sbtf_ins_*` / `sbtf_rep_*`. Dropped so every customizer preview is treated alike |
| Threads connect and account writes | Connecting stores tokens. The `connect/{provider}/url` GET only builds a URL; its `callback` needs the `sbtf_oauth_state` transient, which no REST GET sets, so it cannot complete. Any POST is refused by rule 3 |
| `*_feed_saver_manager_get_feed_settings` | Not verified read-only in every plugin and edition at the time of the decision. Refusing fails closed (the screen that loads it fails). Add it once each handler is read and an allow-list test covers it |
| Reviews `sbr_feed_saver_manager_load_more_sources`, `_load_more_collections`, `_get_source_posts` | Same as above: not verified read-only; the Sources and Collections lists stop after their first page for support |
| Clear cache actions (`sbi_clear_cache` and siblings, Threads clear-cache route) | Writes: they delete feed caches and change what visitors see |
| Zapier actions (`*_zapier_*`) and pages | Generate, revoke and enable integration keys: secrets and outbound data. Also in DENY for pages and REST |
| Saves, imports, deletes, duplicates, syncs, installs, (de)activations, license calls, Temporary Login itself, the Deprecated card | Writes. Not on the allow-list; pages and REST also match DENY |

## Consequences

- A support user cannot change the site through any Smash Balloon admin action, page POST or REST write. A new plugin handler is refused until it is added to `ALLOW` with a test.
- Some screens support can open do not fully work: the customizer preview, the Reviews Sources and Collections "load more", and anything that loads `*_get_feed_settings`. The Temporary Login FAQ should say the customizer preview does not refresh for a support login.
- Adding an action to `ALLOW` is a security change: read the handler in every plugin and edition that registers it, confirm it writes no option, table, transient, cache or remote state, and add a `templogin.php` case. If an action is refused here and later found to be a pure read, record the change against this AgDR.
- Frontend feeds (Load More, comments, Facebook's `get_meta` and `feed_locator`) keep working for a logged-in support user, on base caps, so support sees the frontend feed a visitor sees.
- A refused AJAX call answers 403 with "You do not have permission to do that.", and the shared Settings page shows that line instead of "Try again".
- Known residuals, accepted:
  - `TempLogin.php:18-20`: on a Smash Balloon screen (GET) the grant also holds during other plugins' `admin_menu` and render hooks (`current_screen`, `admin_notices`, `admin_footer`), and during their filters inside an allowed Smash Balloon AJAX or REST call. `init` and `admin_init` get nothing, and the Support API tool page drops other plugins' notices.
  - The customizer preview stays refused while Instagram Free's handler (awesomemotive/instagram-feed, `SBI_Feed_Saver_Manager.php:345-347`) clears the feed cache.
- Found in review and closed in this PR set, listed so they are not reopened: Hakim LOW 1, TikTok's connect return storing a source on a support user's GET (rule 6, sb-common#54); Hakim LOW 2, TikTok settings export rows carrying `access_token` and `refresh_token` (awesomemotive/tiktok-feeds#145, `Utils::get_feeds_list()` drops both).
- Tests: `Packages/Navigation/tests/templogin.php` (allow-list and its read-only word check, refused writes and their 403 message, Zapier, map scan of every legacy save, REST methods and overrides, nopriv clean-name, prefix and named rules, AJAX grant closed at shutdown, TikTok connect return refused, expired user logged out from `admin_menu` on Support, tool POST nonce, render-only grant and menu, tool page notices, owner-only grants, `wp_login` by call) and `Packages/Navigation/tests/navmanager.php` (owner-only System Info by call, released Reviews backend, no tool row for non-support users).

## Artifacts

- awesomemotive/sb-common#54 (branch `fix/SMASH-2970-license-timeout`), commits 02ef156, 08bf6b5, 1403374, f07e729 (this record and review tests) and 4f2582f (Round 10: named nopriv, shutdown, TikTok connect return, expired Support, Reviews backend, tool page menu and notices)
- `Packages/Navigation/TempLogin.php`: `ALLOW`, `NOPRIV`, `REST`, `REST_POST_READS`, `DENY`, `in_scope()`, `tool_post()`, `rest()`, `reads()`, `early()`, `release()`, `menu()`, the nopriv shortcut in `fence()`
- awesomemotive/tiktok-feeds#145: `inc/Common/Utils/Utils.php` `get_feeds_list()`
- Jira SMASH-2970
