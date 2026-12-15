# Changelog

All notable changes to Solo Utilities are listed here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). The last 1.x release is 1.0.10.

## 2.0.0 - 2026-12-10

Changes since 1.0.10.

### Breaking changes and update steps

Solo Utilities 2 works only with Solo 2. Update both together: `composer require "drupal/solo:^2.0" "drupal/solo_utilities:^2.0" -W`. Full route, rollback and the four things the update cannot change for you: see the Solo README, "Upgrading from Solo 1", and `docs/UPGRADING-TO-2.0.md`.

- Requires Drupal `^11.3 || ^12` and PHP 8.3. Drupal 10 and Drupal 11 before 11.3 are no longer supported.
- `composer.json` declares a conflict with Solo older than 2.0, so Composer cannot install Solo Utilities 2 next to Solo 1. Solo 2 requires this module.
- Run `drush updatedb`. It moves the settings of Solo and of every sub-theme from the Solo 1 names to the Solo 2 names and keeps the earlier settings in the database until you restore or replace them. The same update:
  - renames Solo 1 classes in the saved inline CSS setting;
  - raises a popup login z-index below 5002 to 10000;
  - resets comment heading level and form position values that the settings form does not offer to their defaults;
  - gives rules that share a weight in Color Schemes Rules their own weights, in their earlier order.
- Installing Solo Utilities 2 on a Solo 1 site gives the same result as the update.
- The five Color Schemes Rules permissions have lowercase names, such as `administer color schemes rules`. `drush updatedb` moves each role's grants to the new names. The old names stay defined, marked deprecated, and keep working. The entity's admin permission is now `administer color schemes rules` instead of `administer site configuration`.
- After `drush updatedb`, export your configuration (`drush config:export`). The role files in your sync directory still list the old permission names, and importing them unchanged adds the deprecated names again.
- Color Schemes Rules are applied in the weight order set on the admin list, then by label. Before, the weight was ignored.
- Solo's own PHP moved here: preprocess, theme suggestions, the theme settings form (one class per area), generated CSS and feature classes. Sub-theme PHP that names the removed Solo 1 classes `Drupal\solo\SocialIconColor` or `Drupal\solo\SoloIncludes` must change. `drush solo:preflight` lists these.
- Classes that are not public API are marked `@internal`.
- The Color Schemes Rule and Node Width entity types are declared by their attributes only. The Drupal 10 annotations are gone.
- The Search module is not needed. Solo and this module work without it.
- The module no longer migrates block title settings when it is enabled or disabled. The update functions that move them still run.
- Solo's library ids are renamed to `<layer>-<name>`. Stored settings are unchanged, and every old id still works as a deprecated alias. Old class, library and permission names stay supported in 2.x, and no removal version is set.
- Spelling and wording changed: settings form titles are in sentence case without "Tick this box to", settings say "content" instead of "node" and "site" instead of "Drupal", and the footer copyright shows the site name in place of the shipped "Company Name" text. Text you saved prints as typed.
- Links in the README, the package file and the settings help now point to `solo.flashwebcenter.com` and `docs.flashwebcenter.com`.

### Bug fixes

- Social link addresses in the theme settings now refuse `javascript:` and `data:` addresses. Values saved before the update are not changed; check them after updating.
- The per-node width field on the node form and the block title visibility options read Solo 2's setting names (`layout.width.per_node_enabled`, `blocks.title_visibility_enabled`). Before, turning either setting on in Solo 2 had no effect.
- The per-node width is saved only when it is one of the offered widths.
- Comments: a relative comment date ("5 minutes ago") expires from the render cache when its text would change, instead of staying frozen. The heading level and form position settings accept only the values the settings form offers.
- A page varies by what each Color Schemes Rule's conditions depend on (role, path and so on), so a cached page no longer shows the wrong color scheme.
- Body classes `path-node-N`, `path-taxonomy-term-N` and `path-vocabulary-X` are added on every page that carries the node or term (edit form, revisions), as in 1.x. Before, only the view page had them.
- The menu keyboard library is attached after the breakpoint libraries again, as in 1.x.
- A popup login background color stored without its `#` is read again, as in 1.x.
- Generated and typed CSS load after the theme.
- The preloader's inline critical CSS hides the preloader when scripting is off, so a visitor without JavaScript never sees a page stuck behind it.
- Installing Solo Utilities 2 no longer stops with a TypeError on the install path; the migration counters are set before use.
- A text-with-format setting (`footer_copyright_formatted`) moves to its new key instead of being left under the old one. The 29 empty `settings_<region>___r_bg_in` keys that a pre-1.0 development build left behind are removed.
- `drush solo:subtheme` no longer warns that the new theme's info file still names the starter. The `generator:` line core writes there records where the theme came from.
- `drush solo:migrate-classes --content` renames an id only in a same-page link (`href="#id"`). A link to an old id on another page or site is listed as `other-page-link` for review.
- Library definitions accept string attribute values (an external file's integrity and crossorigin). One library can stand in for several old ids, so `solo/font-awesome-7-ex` is built and aliases the 1.x Font Awesome 4, 5 and 6 CDN ids.

### Features

- The Solo upgrade page at `/admin/config/system/solo-upgrade` (**Administer themes** permission), with **Move settings to the new names** and **Restore earlier settings** actions.
- `drush solo:preflight` and the upgrade page scan sub-theme and custom module code and list what must change for Solo 2.
- `drush solo:settings-restore` writes the earlier settings back under the old names.
- `drush solo:migrate-classes` and `drush solo:migrate-classes-rollback` rename Solo 1 classes and ids and undo the run. The renames come from `config/map/solo-rename-map.yml` and `solo-variable-map.yml`. A new `--yml` option is available.
- `drush solo:subtheme` keeps its name, arguments and options and now runs core's `generate-theme` command on Solo's `solo_subtheme` starterkit.
- The `solo_utilities_compat` sub-module, for custom code that still reads Solo settings by their old names or calls the Solo 1 helper functions.
- New setting `layout.flip_breadcrumb_page_title`: a checkbox under the main menu flip shows the breadcrumb before the page title.
- The "Load Google fonts locally" setting covers every font: global, heading, special, site name, page title and preloader.
- Font Awesome settings offer Font Awesome 7 locally or from the CDN. The older versions are removed.
- `ColorSchemesNegotiator::evaluateRules()` is a supported alias. It returns the same scheme as `negotiate()`, which new code should call.
- Region color names have one owner, `config/map/solo-variable-map.yml`. Region colors from settings are always colors, so `--r-background-image` is set only by color schemes.
- `config/map/solo-features.yml` says what each setting is for, and `scripts/check-features.py` fails when a setting has no feature.
- Theme detection, block title, node width and readme services.
- Behavior `ColorSchemesRules` is now `soloUtilitiesColorSchemesRules` (the old name is kept as an alias). The color scheme rule form prints `data-solo-default-value` (the old attribute is still read). The menu debug notice sends `drupalSettings.solo.debugVerbosity` next to the old `debug_verbosity` key.
- The help page follows the drupal.org help text standard (translatable About and Uses sections).
- The Extend and Appearance pages show a short, professional description for every module and theme. Credits, links and version notes moved out of the info files.
- The overview page shows the Solo logo in a header. The package ships `logo.png`.
- New upgrade guide, `docs/UPGRADING-TO-2.0.md`, and the change map from Solo Utilities 1.0.10, `docs/UPGRADE-1.0.10-TO-2.0.0.md`.

### Compatibility

- Drupal `^11.3 || ^12`, PHP 8.3. Requires the Node module from Drupal core.
- Requires Solo 2.0 or later; Composer refuses Solo older than 2.0.
- JavaScript follows Drupal core's ESLint and Prettier rules. As in core's own JavaScript, files no longer start with `'use strict';`.
