# Upgrading Solo from 1.0.39 to 2.0

Every command in this guide, in the order you run it, is also listed on one page: `docs/COMMANDS.md`.

This guide covers every change between Solo 1.0.39 (the last 1.x release) and Solo 2.0, and every step a site owner or sub-theme author has to take. It is long on purpose: read the sections that apply to your site and skip the rest. A complete, automatically generated list of every changed file, setting, class and library is in `docs/UPGRADE-1.0.39-TO-2.0.0.md`. This guide does not repeat it. The full list of renamed classes, ids, CSS variables, files, library ids and JavaScript names is in `docs/CLASS-MIGRATION.md`. A shorter page for site builders is on the documentation site: https://docs.flashwebcenter.com/solo/upgrading-from-solo-1. The documentation for the theme is at https://docs.flashwebcenter.com/solo.

In Solo 2 the theme's settings form and all of its logic live in the Solo Utilities module. The theme requires it, and the update installs it for you if it is missing. The Solo Utilities side of the upgrade, with its drush commands, is described in `solo_utilities/docs/UPGRADING-TO-2.0.md` and in the documentation at https://docs.flashwebcenter.com/solo-utilities.

## Who should read this

- You run a site on Solo 1.0.39 and want to move to 2.0: read the whole guide once, then follow "Update steps" and "Steps you must do by hand".
- You have a sub-theme of Solo, or a custom module that calls Solo functions, copies Solo templates or uses Solo class names: read "Find what your code needs", "Templates", "Classes, ids and CSS" and "JavaScript and libraries".
- You use Color Schemes Rules: read "Color Schemes Rules".
- You install Solo 2.0 on a new site: nothing here applies. A fresh install starts on the 2.0 names. The install steps are at https://docs.flashwebcenter.com/solo/requirements-and-installation.

## Before you start

1. **Back up the database and the files folder.** The update rewrites the stored settings of Solo and of every sub-theme. It also changes the inline CSS setting, the popup login layer setting and, if you use them, Color Schemes Rules and their permissions. The update keeps a copy of the old settings (see "Going back"), but a database backup is the way back for everything else.
2. **Check your core version and PHP version.** Solo 2.0 requires Drupal 11.3 or later and PHP 8.3 or later. The info file states `core_version_requirement: ^11.3 || ^12` and `composer.json` requires `"php": ">=8.3"`. Update Drupal core before you update Solo.
3. **Update Solo to 1.0.39 first.** A site on a Solo release older than 1.0.32 that never ran the update named `solo_post_update_schema_compliance` is refused by Drupal core, because Solo 2.0 removed that update and declares it as removed since 1.0.32. Updating to 1.0.39 first runs it.
4. **Commit or copy your custom sub-theme and custom modules.** The class migration command rewrites files in place when you run it with `--apply`.
5. **Plan to run the preflight after the update.** The command `drush solo:preflight` belongs to Solo Utilities 2, so you can use it once that module is enabled. See "Find what your code needs".
6. **Try the update on a copy of the site first** if you have one.

## Update steps

1. Update the code with Composer. Solo 2.0 requires Solo Utilities 2.0, and Solo Utilities 2.0 refuses to install next to a Solo release below 2.0, so update both in one command:

   `composer require "drupal/solo:^2.0" "drupal/solo_utilities:^2.0" -W`

   If you already use Solo Utilities 1.x, the same command replaces it. If you do not use it yet, Composer adds it.
2. If `drush updb` or `update.php` stops with a message that the theme needs the Solo Utilities module, enable the module first and run the updates again: `drush en solo_utilities`, then `drush updb`. The Solo 2.0 info file lists Solo Utilities as a dependency of the theme.
3. Run the database updates: `drush updb`. Do this before anything else, so the settings are in their new places.
4. Clear the caches: `drush cr`.
5. Read the messages that `drush updb` printed. Each update reports what it did.
6. Continue with the sections for your site, then the checks at the end.

### What runs automatically

Drupal runs update functions first (`hook_update_N`), then post-update functions. It runs post-update functions in alphabetical order of their full function names, across all modules, so the order below is not the order of the files. Solo has no update functions of its own. Solo Utilities has three, `solo_utilities_update_8001()` to `solo_utilities_update_8003()` (`solo_utilities.install:112, :122, :131`), and they already existed in Solo Utilities 1.0.10, so a site on 1.0.x does not run them again. Everything else is post-updates. Items 1 and 2 below describe the first post-update and what it triggers, items 3 to 8 are the six post-updates of Solo Utilities. They apply to a 1.0.39 site.

1. **Install Solo Utilities** (`solo_post_update_install_solo_utilities()`, `solo.post_update.php:24`). If the Solo Utilities module is not enabled, this update enables it. Drupal marks a newly installed module's own post-updates as already run, so for this site the settings migration, the inline CSS rename and the popup login layer update run during the installation itself (see the next paragraph). If Solo Utilities is already enabled, this update does nothing and reports: "Solo Utilities was already enabled; its own update migrates the Solo settings."
2. **What runs when Solo Utilities is installed by update 1.** On a site where Solo Utilities was just installed by step 1, three things run inside the installation, in this order: the settings migration for Solo and every sub-theme, the inline CSS class rename and the popup login layer update (`SettingsUpgradeHooks::modulesInstalled()`, `solo_utilities/src/Hook/SettingsUpgradeHooks.php:90-124`). If any of them fails, the module's own updates are opened again and the update is reported as failed, so the next `drush updb` tries again. Each step can safely run twice.
3. `solo_utilities_post_update_color_schemes_rule_weights()` (`solo_utilities.post_update.php:164`). Only matters if you have Color Schemes Rules. Rules now run in order of their weight. If two or more rules share a weight, this update renumbers all rules 0, 1, 2 and so on, so the rules that tied keep the order they had before. If no two rules share a weight, nothing changes.
4. `solo_utilities_post_update_lowercase_color_schemes_permissions()` (`solo_utilities.post_update.php:93`). Renames the five Color Schemes Rules permissions to lowercase names and moves them on every role that held them. The new names are administer color schemes rules, view color schemes rules, create color schemes rules, edit color schemes rules and delete color schemes rules. A role that cannot be saved is skipped, named in the message and in the log, and keeps the old names, which still work.
5. `solo_utilities_post_update_migrate_theme_settings()` (`solo_utilities.post_update.php:19`). Moves every Solo setting to its new name, theme by theme, for Solo and every sub-theme. A theme that fails is left as it was and the others finish. The update then names the failed themes, stays pending, and the next `drush updb` retries only those themes. The message also lists settings it left in place or could not move.
6. `solo_utilities_post_update_normalise_choice_settings()` (`solo_utilities.post_update.php:204`). Resets any stored choice that Solo 2 no longer offers to its default. This is how a removed font choice becomes the default font. See "Fonts".
7. `solo_utilities_post_update_raise_popup_login_z_index()` (`solo_utilities.post_update.php:231`). The popup login layer now has a floor of 5002, above the primary sidebar menu (5001) and the fixed search and cookie notice (5000). A stored value below 5002 is set to 10000. A value at or above 5002, a missing value and a value that is not a number are left alone.
8. `solo_utilities_post_update_rename_classes_in_inline_css()` (`solo_utilities.post_update.php:70`). Renames Solo 1 class names inside the inline CSS setting of Solo and of its sub-themes, for the names the map lists with a rename. It reports how many lines it renamed and how many items you must check by hand. For those, run `drush solo:migrate-classes <your theme> --stored` (see "Classes, ids and CSS").

What the updates do not do: they do not change your theme files, your block, Views or text format configuration, or your content. Those are yours, and `drush solo:migrate-classes` handles them only when you run it.

A sub-theme that you install after the update is migrated when it is installed (`themes_installed`, `SettingsUpgradeHooks.php:48`).

Every update checks what is already in place before it changes anything, so a second `drush updb` changes nothing further.

## Going back: the settings backup

Before the migration changes a theme, it saves that theme's raw old settings. The copy sits in the key-value collection `solo_utilities.settings_backup` and holds real settings, so never export or log it (`SettingsMigrator.php:40`).

If you must go back to Solo 1 without restoring the database, run this before you put the Solo 1 code back:

`drush solo:settings-restore`

The command warns you that settings saved after the migration are lost, and that a configuration export made with the new names has no reverse transform: restore that from version control by hand. It then asks for confirmation (the default is no) and replaces the settings of every migrated Solo theme with the backup. It prints one line for each theme restored and each theme skipped, and it exits with a failure code if any theme could not be restored. If there is nothing to restore it says so.

<!-- Sources: solo_utilities/src/Drush/Commands/SoloSettingsRestoreCommands.php:32-76; SettingsMigrator.php:40 -->

## Find what your code needs

Run the preflight. It is read only: it writes no file and changes no setting.

`drush solo:preflight`

It scans your Solo sub-themes and custom modules and prints each finding as a type, a file and line, and a detail. It also tells you whether Solo Utilities is enabled. It exits with 0 when nothing needs a change, 1 when it listed at least one finding, and 2 when the Solo theme is not found. The finding types include:

- `function_call`: your code calls a Solo 1 function that no longer exists. Change the call.
- `solo_include`: a template of yours includes a Solo partial. Compare it with the Solo 2 partial.
- `library_override`: a `libraries-override` or `libraries-extend` names a Solo library or file that changed.
- `copied_template`: your sub-theme has its own copy of a Solo template that changed.
- `config_read`: your code reads a Solo setting by its old name.
- `settings_call`: your code reads a setting by an old name with `theme_get_setting()` or `getSetting()`. The compatibility module answers these calls.
- `form_alter`: a form alter of yours is aimed at an old form element.
- `config_override`: a `settings.php` override sets an old setting key. The scanner finds it through the configuration overrides and never opens `settings.php`.
- `class_use`: your PHP code names a Solo 1 class that Solo 2 removed.

Five Solo 1 helper functions of Solo Utilities, and the old setting names that `theme_get_setting()` accepted, keep working through the optional Solo Utilities Compatibility module. Enable it only if the preflight lists such code, change the calls, then uninstall it. See the Solo Utilities guide.

<!-- Sources: solo_utilities/src/Drush/Commands/SoloPreflightCommands.php:29-93; solo_utilities/src/Service/SoloReadinessScanner.php:27-35,39-58; solo_utilities/modules/solo_utilities_compat/solo_utilities_compat.info.yml:3 -->

## Templates

54 templates and 56 partials changed between 1.0.39 and 2.0. The full list is in `docs/UPGRADE-1.0.39-TO-2.0.0.md`.

- If your sub-theme does not copy any Solo template, there is nothing to do.
- If your sub-theme copies a Solo template, run `drush solo:preflight`, then compare each listed template with the Solo 2 version and copy your changes over.
- If your templates include `@solo/partials/...`, the preflight reports them. Check each one.

## Classes, ids and CSS

Solo 2 renamed its CSS classes, ids, data attributes, CSS variables, once ids and library ids. Old library ids keep working for now, as described in "JavaScript and libraries". Old class names do not keep working: a stylesheet or template of yours that selects an old Solo class no longer matches Solo 2 markup. The full list of old and new names is in `docs/CLASS-MIGRATION.md`.

The command that does the renaming is `drush solo:migrate-classes`. It makes no change unless you add `--apply`.

1. Run `drush updb` first, so the settings are in their new places.
2. Save a copy of your theme, or commit it to Git. For `--stored` and `--content`, take a database backup too.
3. Dry run, with a report:

   `drush solo:migrate-classes mytheme --stored --content --report=solo-report.md`

   Nothing is written, in files or in the database. The target is a theme machine name, or a directory inside the Drupal root such as `web/themes/custom/mytheme` or `web/modules/custom/my_module`. A relative path is looked up from the current folder, then the Composer project folder, then the Drupal root. The report is a new Markdown file with mode 0600 that lists every change and every item to check by hand. A relative name that would land inside the web root goes to the Composer project folder, and an absolute path inside the web root is refused.
4. Read the report.
5. Apply the file changes:

   `drush solo:migrate-classes mytheme --apply`

6. Apply files, configuration and content, after a database backup that you have checked restores:

   `drush solo:migrate-classes mytheme --stored --content --apply --backup-confirmed --report=solo-report.md`

7. Clear the caches with `drush cr`, then check your pages.

The options, as the command states them:

| Option | What it does |
|---|---|
| `--apply` | Writes the changes. Without it nothing is written. |
| `--report=FILE` | Writes the Markdown report, even in a dry run. |
| `--yml` | Also rewrites renamed library ids in the `.info.yml` and `.libraries.yml` files of the target (`libraries-override`, `libraries-extend` and `dependencies`). Without it they are only reported. |
| `--ext=css,js` | Narrows the file types. Allowed: css, scss, sass, less, twig, js, theme, php, module, inc. |
| `--stored` | Also renames classes stored in configuration: the Solo inline CSS, Dynamic CSS and Dynamic JS settings, Block Class classes, Views classes and text format allowed tags (with CKEditor 5). Files under `sites/*/files` are reported, never written. |
| `--content` | Also renames Solo ids (only ids) in formatted text fields, paragraphs, Layout Builder inline blocks and menu link attributes. The default revision and the latest draft are rewritten, older revisions are counted and left. With `--apply` each changed item is saved as a new revision, and `--backup-confirmed` and `--report` are required. |
| `--backup-confirmed` | With `--apply --content`: you have taken a database backup and checked that it restores. Without it the command refuses and writes nothing. |
| `--revision-user=ID` | The user id or account name recorded as the author of the new revisions. When not given: user 1. |
| `--limit=N` and `--from=TYPE:ID` | Handle at most N content items, then stop and print the `--from` value to carry on. |
| `--max-failures=N` | Stop after N content items failed. When not given: 10. |

A run with `--apply` and `--stored` or `--content` and `--report` also writes a rollback log next to the report, for example `solo-report.md.rollback.jsonl`. A run that only changes files in your sub-theme writes no rollback log; undo it from your own copy or version control of the sub-theme. To undo stored or content changes with the log, dry run first, then apply:

`drush solo:migrate-classes-rollback solo-report.md.rollback.jsonl`

`drush solo:migrate-classes-rollback solo-report.md.rollback.jsonl --apply`

The rollback dry run lists what would be restored and every conflict. It accepts `--apply`, `--revision-user` and `--max-failures`.

What you can expect in the report:

- Class names that Solo 2 renamed are rewritten in `.css .scss .sass .less .twig .js` files when you apply. Files with the extensions `.theme .php .module .inc` are reported, never rewritten. Change those by hand.
- Some names are reported and not rewritten, because a person has to choose. Two names are context-dependent, where Solo 2 has two possible new names. 19 generic words, such as `header` and `rss`, are renamed only when they are chained to a Solo class or id.
- The report lists 38 class names as removed, because Solo 2 has no new element for them. Most were printed only inside the Solo 1 theme settings form, never on visitor pages. They matter only if a rule of yours styled the old settings page. One of them, `fa-ext`, was styled on visitor pages but Solo never printed it, so a custom icon that carries it loses a font size. Some of the names are common words, such as `info` and `status`. If the report lists one of those in your own theme, it is a line for your attention, and nothing in your theme needs to change because of Solo.
- The inline CSS setting is already renamed by the update (item 8 above), so a dry run with `--stored` should report only what a person must check.

The CSS variable `--vertical-tabs-menu-width` was used only to style the 1.0.39 theme settings form. It is removed in Solo 2 and has no replacement. If your own CSS sets or reads it, remove that line.

## Fonts

Solo 2 no longer ships 205 font files that 1.0.39 shipped. If you picked one of the removed fonts in the Solo settings, the update resets that choice to the default font (`solo_utilities_post_update_normalise_choice_settings()`, item 6 above). Open the Solo settings and choose another font if you want a different one.

## JavaScript and libraries

- **Library ids.** The old library ids that Solo 2 renamed keep working as deprecated aliases. Using one prints this deprecation message, where the library id and its replacement are filled in: "The %library_id% asset library is deprecated in solo 2.0.0. Use {use} instead." (`SoloLibraryDefinitions.php:44`). Rewrite them with `drush solo:migrate-classes mytheme --apply --yml` when you have time. The library `solo/w3-css` is reported, not rewritten: pick its replacement from the list in `docs/CLASS-MIGRATION.md`.
- **JavaScript behavior names.** Old behavior names keep working through aliases. Custom JavaScript that uses Solo once ids, or loads one of the four removed JavaScript files, must use the new names in `docs/CLASS-MIGRATION.md`. The migration command reports JavaScript file renames and leaves the change to you.
- **Stylesheets.** If your theme overrides or loads a Solo CSS file by path, use the new path from `docs/CLASS-MIGRATION.md`. The command reports these.
- **PHP.** The method `ColorSchemesNegotiator::evaluateRules()` is kept, so code written for Solo Utilities 1 keeps working, and returns the same scheme as `::negotiate()`. New code should call `::negotiate()` and apply its cacheability to the render array (`ColorSchemesNegotiator.php:115`).

## Color Schemes Rules

Two things changed. The permissions have lowercase names (update item 4), and rules now run by weight, then label, where before they ran in the order the system returned them and ignored the weight. Update item 3 renumbers tied weights so that the scheme each page shows stays the same. After the update, open Color Schemes Rules and check your rules in their order.

## Steps you must do by hand

Every item below is something the update cannot do for you. Work through the ones that apply to your site.

1. **Update Drupal core to 11.3 or later, and PHP to 8.3 or later,** and Solo to 1.0.39, before you update to Solo 2.0.
2. **Read the messages `drush updb` printed.** Fix by hand any `settings.php` override or module code that still uses an old setting name.
3. **Run `drush solo:preflight`.** Change every function call, template, partial and library override it lists. If it lists the removed Solo Utilities helper functions, enable Solo Utilities Compatibility, change the calls, then uninstall the module.
4. **Run `drush solo:migrate-classes`** on your sub-theme and custom modules, then with `--stored`, then with `--content` if you use Solo ids in text. Dry run first, report read, then `--apply`.
5. **Change PHP files by hand.** The migration command only reports `.theme`, `.php`, `.module` and `.inc` files.
6. **Replace `solo/w3-css`** if your theme loads it.
7. **Check your custom JavaScript** for removed files and once ids.
8. **Remove `--vertical-tabs-menu-width`** from your own CSS, if you used it.
9. **Choose a font** if the font you used was removed.
10. **Check your Color Schemes Rules** and the roles that may administer them.
11. **Classes typed into body fields** are not renamed by any command. Search your content for old class names you used.

## What we found when we upgraded a real site

Before release we ran this guide, step by step, on a copy of a working site with 425 published pages. We did it twice. The first run used a site that already had Solo 1.0.39 and Solo Utilities 1.0.10. The second run used a fresh copy where we uninstalled Solo Utilities first, so the update had to install it.

- On the first copy, `drush updb` took 25 seconds, finished without an error and left nothing pending. Seven post-updates were waiting before it ran.
- On the second copy, the update installed Solo Utilities itself, as described in "What runs automatically". `drush en solo_utilities` was not needed. The update took 17 seconds, and a second `drush updb` reported nothing to update. The update message lists what changed: how many themes were checked and which changed, how many lines of inline CSS were renamed, and which themes had the popup login layer raised. A site that already had Solo Utilities sees the same facts from that module's own updates.
- The first copy had no old class names in its inline CSS and no low popup login value, so the update correctly changed neither. To test those two steps, we added old Solo 1 class names and a low popup login layer value to the second copy before updating. After the update, the old class names inside the inline CSS had their new names, and a line of the site's own CSS was left alone. The popup login layer values of 3000 and 5001, both below the floor of 5002, were raised to 10000.
- The update saves a backup of a theme's settings only for themes whose settings change. On this site it checked 11 themes, 3 of them had stored settings to change, and the backup held 3 entries. Do not expect one backup entry per theme.
- `drush solo:preflight` listed 53 items across five of the site's own themes and modules. It wrote nothing and exited with 1, which means it found items to review.
- We ran `drush solo:migrate-classes` on a copy of a sub-theme into which we had put three Solo 1 class names. The dry run reported 3 lines to change and changed nothing. `--apply` changed those 3 lines to the new class names from the map. A run that only changes files writes no rollback log, as the guide says in "Classes, ids and CSS". A run with `--apply --stored --report` wrote one, and the rollback restored the stored value, with the site's own class kept.
- We opened every published page, the front page, the login page and one address that does not exist: 427 answered normally and the one that does not exist answered "not found", as expected. The pages are large, about 0.9 MB each, so crawl them one after another rather than with many parallel requests.
- In the browser we opened the front page, three content pages and the Solo settings page. The console had no messages from the site.


## Check your site after the update

1. Open the front page, a node page, a page with the primary menu on a narrow screen, and the popup login and the search. Compare them with the same pages before the update.
2. Open Appearance, Solo settings, and confirm your colors, fonts, regions and footer text are still there.
3. Run `drush solo:preflight` again. It should list nothing for your code, or only the items you decided to keep.
4. Run `drush solo:migrate-classes` in dry run mode again. It should report nothing that you have not already decided.
5. Log in as an editor and check that the text editor shows your styles.
6. Open the browser console on a few pages and confirm it reports no JavaScript errors.
7. Run `drush updb` once more. It should report that there is nothing to update.
8. Read the Drupal status report (Reports, Status report) and the recent log messages for Solo and Solo Utilities.

## Getting help

- Upgrade page on the documentation site: https://docs.flashwebcenter.com/solo/upgrading-from-solo-1
- Solo documentation: https://docs.flashwebcenter.com/solo
- Requirements and installation: https://docs.flashwebcenter.com/solo/requirements-and-installation
- Solo Utilities documentation: https://docs.flashwebcenter.com/solo-utilities
- Project page: https://www.drupal.org/project/solo
- Issue queue: https://www.drupal.org/project/issues/solo

When you report a problem, say which version you updated from, which version you updated to, and quote the message that `drush updb` printed.
