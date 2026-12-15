# Commands for upgrading Solo from 1.0 to 2.0

Every command used during the upgrade, in the order you run them. Run them from your project folder, the one with `composer.json`.

The full guide, with the reason for each step, is `docs/UPGRADING-TO-2.0.md`. The list of every renamed class, variable and id is `docs/CLASS-MIGRATION.md`.

The Drush commands that start with `solo:` belong to Solo Utilities 2, which Solo 2 requires. They are available once Solo Utilities is enabled.

## 1. Before you update

Update Solo to 1.0.39 first if the site runs an older 1.0 release, and take a database backup.

| Command | What it does |
|---|---|
| `drush maintenance:mode 1` | Optional. Puts the site in maintenance mode while you update. |

## 2. Update the code

Solo 2.0 and Solo Utilities 2.0 each refuse to install next to the older major version of the other, so update both in one command:

```
composer require "drupal/solo:^2.0" "drupal/solo_utilities:^2.0" -W
```

If the site does not use Solo Utilities yet, the same command adds it.

## 3. Run the database updates

| Command | What it does |
|---|---|
| `drush updatedb:status` | Optional. Lists the updates that are waiting, without running them. |
| `drush en solo_utilities` | Only if `drush updb` stops with a message that the theme needs Solo Utilities. Then run `drush updb` again. |
| `drush updb` | Enables Solo Utilities if needed, moves every Solo setting to its new name for Solo and every sub-theme (keeping a backup of the old settings), renames classes in the inline CSS setting, resets removed choices to their defaults, raises the popup login layer, and updates Color Schemes Rules weights and permissions. Read the messages it prints. |
| `drush cr` | Rebuilds the caches. |
| `drush config:export` | Exports the configuration, so other environments get the new setting names. Commit the export. |
| `drush maintenance:mode 0` | Takes the site out of maintenance mode, if you turned it on. |

If you cannot use Drush, open `/update.php` in the browser instead of `drush updb`, then clear the caches at Configuration, Development, Performance.

## 4. Find what your own code needs

```
drush solo:preflight
```

Read only: it writes no file and changes no setting. It scans your Solo sub-themes and custom modules and lists each finding with its type, file and line: calls to removed functions, copied templates that changed, library overrides, old setting names in code or in `settings.php` overrides, and form alters aimed at old form elements. It exits with 0 when nothing needs a change, 1 when it listed findings, and 2 when the Solo theme is not found.

If the preflight lists calls to old Solo 1 helper functions or old setting names, you can enable the compatibility module while you change that code, then uninstall it:

| Command | What it does |
|---|---|
| `drush en solo_utilities_compat` | Keeps five Solo 1 helper functions and the old setting names working. |
| `drush pm:uninstall solo_utilities_compat` | Removes it once your code uses the new names. |

## 5. Rename the old classes in your own code, configuration and content

The command does a dry run by default and writes nothing until you add `--apply`.

Dry run of files, configuration and content, with a full report:

```
drush solo:migrate-classes mytheme --stored --content --report=solo-report.md
```

Read the report, take a database backup and check that it restores, then apply:

```
drush solo:migrate-classes mytheme --stored --content --apply --backup-confirmed --report=solo-report.md
```

`mytheme` is your theme's machine name or a folder inside the Drupal root, such as `web/themes/custom/mytheme` or `web/modules/custom/my_module`.

| Option | What it does |
|---|---|
| (none) | Dry run. Counts what would change in the target's files. |
| `--apply` | Writes the changes. |
| `--report=FILE` | Writes a Markdown report of every change and every item to check by hand to a new file, even in a dry run. |
| `--stored` | Also renames classes stored in configuration: the Solo inline CSS, Dynamic CSS and Dynamic JS settings, Block Class classes, Views classes and text formats. |
| `--content` | Also renames Solo ids in formatted text fields, paragraphs, Layout Builder inline blocks and menu link attributes. |
| `--backup-confirmed` | Required with `--apply --content`: confirms you have a database backup that restores. Without it the command refuses and writes nothing. |
| `--yml` | Also rewrites renamed library ids in the target's `.info.yml` and `.libraries.yml` files. |
| `--ext=css,js` | Only these file types. Allowed: css, scss, sass, less, twig, js, theme, php, module, inc. |
| `--revision-user=USER` | User id or account name recorded as the author of new content revisions. Default: user 1. |
| `--limit=N` | Handles at most N content items, then stops and prints the `--from` value to carry on. |
| `--from=TYPE:ID` | Starts at this content item, as printed by `--limit`. |
| `--max-failures=N` | Stops after N content items failed. Default: 10. |

After applying, run `drush cr` and check your pages.

### Undo a class migration of content and configuration

A run with `--apply`, `--report` and `--stored` or `--content` also writes a rollback log next to the report, ending in `.rollback.jsonl`. Without `--report` there is no rollback log.

| Command | What it does |
|---|---|
| `drush solo:migrate-classes-rollback solo-report.md.rollback.jsonl` | Dry run: lists what would be restored and every conflict. |
| `drush solo:migrate-classes-rollback solo-report.md.rollback.jsonl --apply` | Restores the values. Accepts `--revision-user` and `--max-failures` too. |

## 6. Going back to Solo 1

If you must return to Solo 1 without restoring the database, run this before you put the Solo 1 code back:

```
drush solo:settings-restore
```

It replaces the settings of every migrated Solo theme with the backup taken before the migration. It asks for confirmation first (the default is no). Settings saved after the migration are lost, and a configuration export made with the new names must be restored from version control by hand.

## 7. Other Solo Utilities commands

| Command | What it does |
|---|---|
| `drush solo:subtheme my_theme` | Creates `themes/custom/my_theme` from the Solo starter. Add `--label="My Site"` for a custom name. |
| `drush theme:install my_theme` | Installs the new sub-theme. |
| `drush config:set system.theme default my_theme -y` | Makes it the default theme. |

## 8. Check the result

| Command | What you should see |
|---|---|
| `drush updb` | "No pending updates." Every update checks what is already in place, so a second run changes nothing. |
| `drush solo:preflight` | Exit code 0 and no findings, once your code is changed. |
| `drush cr` | Finishes without errors. |

When you report a problem, say which version you updated from and to, and quote the message `drush updb` printed.
