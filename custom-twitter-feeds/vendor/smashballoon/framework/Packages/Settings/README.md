# Settings Package

The shared Settings page from the SBR-83 spec (Settings Component Kit plus the plugin mockups). It replaces the body of each family plugin's existing Settings page from sb-common, with no plugin code. The plugin keeps its menu entry, page slug, option keys, AJAX actions, nonces and capabilities.

## Files

| File | What it is |
|---|---|
| `schema-data.php` | Shared settings, defined once: tabs > sections > controls. Plain data, no WordPress calls. |
| `maps/<plugin>.php` | Per plugin: option bindings, shared keys it omits, plan gating, its own copy where the mockup words a shared setting differently, and its plugin-only controls. Plain data. |
| `Schema.php` | Joins schema + map into the cards the template renders. |
| `SettingsPage.php` | Render, enqueue, save (AJAX `sb_settings_save_<plugin>`). |
| `Takeover.php` | Swaps the render callback on each claimed plugin's settings page, save side effects. Booted from `Utilities/functions.php`. |
| `Sources.php` | Read-only lookups: sources table, feeds for export, license expiry. |
| `templates/`, `assets/`, `icons.php` | One implementation of every component. CSS is ported from the mockups and tokens.css, scoped to `#sb-settings`. |

## Saved values carry over

- Controls read the option and key the plugin saves today. Nothing is copied, renamed or migrated.
- Save reads only registered, editable fields and writes only values that changed, in the plugin's own stored shape (`'on'`, `true`, `'1'`, `''`...). Every other key in an array option stays byte-identical. An untouched save writes nothing.
- Stored select values the new list does not offer stay selectable. Deprecated controls are read-only and never in the save set.
- After a save that wrote something, `sb_settings_saved` fires and the takeover runs the plugin's own save side effects (cron restart, cache clear, usage tracking schedule).

## Opt-in

A plugin build that ships without its own settings UI calls `Takeover::claim( '<map id>' )` (its bundled copy) on every admin load, AJAX included. Only claimed plugins are taken over, at any version. Older builds never claim, so they keep their own settings page even when a newer plugin's copy owns the takeover. There is no switch back to a plugin's old page: the claiming build no longer has one. Saved options are the plugin's own, so a downgrade reads them as before.

The highest `Takeover::VERSION` among the bundled copies owns the takeover; ties go to the first copy loaded.

Social Wall's Settings is the `sbsw#/settings` route of its React app. The takeover keeps the app and renders the shared page next to it; it shows while `#/settings/<tab>` is open and the app is hidden. Cron resets only when the check interval changed, as its own save does.

## Check

```
php -d zend.assertions=1 -d assert.exception=1 Packages/Settings/tests/check.php
```

Covers: every map in both plans renders, untouched save writes nothing, a single change moves only that key, legacy shapes survive, invalid input writes nothing, every map key resolves to a schema entry, and every plugin renders exactly its mockup's option list (`tests/mockup-options.json`).

## Port to sb-framework

Maps 1:1: tabs (`id`, `label`, `sections`), sections (`id`, `label`, `description`, `controls`), controls (`key`, `type`, `label`, `help`, `options [{value,label}]`, `condition`, `placeholder`, `ariaLabel`, `buttonLabel`, `icon`, `variant`), types `toggle`, `select`, `text`, `number`, `email`, `action`, `group`, `custom`. Section ids reuse `caching`, `gdpr`, `custom-code`, `preserve-settings`.

Gaps (new in this schema, not in SchemaForm yet):

- `group` with `prefix` (input cluster) and `variant: timeset` (schedule time picker shown by `condition`).
- Revealer: a control whose `condition` points at the toggle right before it renders in a tinted band.
- `custom` components: `license`, `sources`, `translations`, `ai_agents`.
- `status` (read-only status line), `note` (row with only sub copy), `badge`, row `variant: xsell`, `nextcheck`.
- Section `variant: deprecated` (read-only rows) and section `footer` (upgrade strip).
- `plan` (`pro` / `free` / `elite`) hides by plan; SchemaForm's `gate` locks instead.
- The binding layer (`maps/*.php` `bind`) stays outside the schema because sb-framework stores options differently.

Order: copy `schema-data.php` to JSON, add the gap types to SchemaForm, then swap the binding layer for sb-framework's store.
