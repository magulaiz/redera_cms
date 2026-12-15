# Upgrading Solo Utilities from 1.0.10 to 2.0

This page covers the Solo Utilities side of the move from Solo Utilities 1.0.10 (the last 1.x release) to 2.0. The steps for your site are in the Solo guide, which this page does not repeat: `solo/docs/UPGRADING-TO-2.0.md` in the Solo project, and the documentation page https://docs.flashwebcenter.com/solo/upgrading-from-solo-1. The documentation for this module is at https://docs.flashwebcenter.com/solo-utilities. A complete, generated list of every change is in `docs/UPGRADE-1.0.10-TO-2.0.0.md`.

## What the module does in the upgrade

In Solo 2 this module holds all of the theme's logic and its settings form. It carries the tools that move a Solo 1 site to Solo 2:

- It migrates the settings of Solo and of every sub-theme to their new names, and keeps a backup of the old settings.
- It renames Solo 1 class names inside the inline CSS setting, and raises a popup login layer value that is too low.
- It renames the Color Schemes Rules permissions and keeps the order of your rules.
- It provides four drush commands for the upgrade (below).
- It ships one optional sub-module, Solo Utilities Compatibility.

The update functions and their order are listed in the Solo guide, section "What runs automatically". Solo Utilities has no change that needs a separate step from you.

## Requirements and Composer

Solo Utilities 2.0 requires Drupal 11.3 or later and PHP 8.3 or later, and the Node module from Drupal core (`composer.json` require section, `solo_utilities.info.yml`). Its `composer.json` refuses to install next to a Solo release below 2.0. Solo 2.0 in turn requires Solo Utilities 2.0. Update both together:

`composer require "drupal/solo:^2.0" "drupal/solo_utilities:^2.0" -W`

If your site did not use Solo Utilities 1.x, the Solo update installs the module for you. If the updates stop because the theme needs the module, run `drush en solo_utilities` and then `drush updb`.

<!-- Sources: solo_utilities/composer.json:25-31; solo_utilities/solo_utilities.info.yml:5-9; solo/composer.json:25-29; solo/solo.info.yml:8-9 -->

## Drush commands

| Command | What it does |
|---|---|
| `drush solo:preflight` | Read only. Scans Solo sub-themes and custom modules and lists what Solo 2 will change for them. Exit code 0 when nothing needs a change, 1 when it listed something, 2 when Solo is not found. |
| `drush solo:migrate-classes <target>` | Renames Solo 1 classes, ids, library ids and other names in your files, and with `--stored` and `--content` in configuration and content. A dry run unless you add `--apply`. |
| `drush solo:migrate-classes-rollback <log>` | Restores the values that a migration changed, from its rollback log. A dry run unless you add `--apply`. |
| `drush solo:settings-restore` | Replaces the settings of every migrated Solo theme with the backup taken before the migration. Run it before you put the Solo 1 code back. It asks for confirmation. |

The options and the steps for the class migration are in the Solo guide, section "Classes, ids and CSS". The backup and restore are in its section "Going back".

<!-- Sources: solo_utilities/src/Drush/Commands/SoloPreflightCommands.php:29-93; SoloClassMigrateCommands.php:93-111, 469-474; SoloSettingsRestoreCommands.php:32-76 -->

## Solo Utilities Compatibility

Solo Utilities Compatibility (`solo_utilities_compat`) keeps custom code working that reads Solo settings by their old names or calls the Solo 1 helper functions. Install it only when `drush solo:preflight` reports such code. Change the calls, then uninstall it.

## If your custom code uses Solo Utilities directly

- Five Solo Utilities 1.x helper functions were removed. The compatibility module provides them again. The preflight lists any call.
- A hook class that was fetched by its service id, `Drupal\solo_utilities\Hook\SoloUtilitiesHooks`, no longer exists. Only custom code that fetched it by that id is affected.
- The JavaScript behavior `ColorSchemesRules` is removed. This affects only custom JavaScript that called it.
- `ColorSchemesNegotiator::evaluateRules()` is kept, so code written for Solo Utilities 1 keeps working, and returns the same scheme as `::negotiate()`. New code should call `::negotiate()` and apply its cacheability to the render array (`ColorSchemesNegotiator.php:115`).

## Getting help

- Solo Utilities documentation: https://docs.flashwebcenter.com/solo-utilities
- Upgrade page on the documentation site: https://docs.flashwebcenter.com/solo/upgrading-from-solo-1
- Project page: https://www.drupal.org/project/solo_utilities
- Issue queue: https://www.drupal.org/project/issues/solo_utilities

When you report a problem, say which version you updated from, which version you updated to, and quote the message that `drush updb` printed.
