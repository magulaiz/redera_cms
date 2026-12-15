<?php

declare(strict_types=1);

namespace Drupal\solo_utilities\Upgrade;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\layout_builder\InlineBlockUsageInterface;
use Drupal\solo_utilities\Migration\SoloClassMap;
use Drupal\solo_utilities\Migration\StoredClassMigrator;
use Drupal\solo_utilities\Theme\SoloThemeDetectionInterface;

/**
 * The stored-settings steps that follow the Solo 1 to 2 settings migration.
 *
 * Two callers share them: their own post-updates, on a site that already had
 * this module, and hook_modules_installed, on a site where Solo's post-update
 * installs it (core marks a new module's post-updates as already run). Both
 * steps are idempotent, so running them twice changes nothing the second time.
 *
 * @internal
 */
final class PostMigrationSteps {

  /**
   * The lowest popup login z-index above the sidebar menu layer (5001).
   */
  public const POPUP_LOGIN_Z_INDEX_FLOOR = 5002;

  /**
   * The value a stored z-index below the floor is raised to.
   */
  public const POPUP_LOGIN_Z_INDEX_DEFAULT = 10000;

  /**
   * What hook_modules_installed did, kept for Solo's post-update to report.
   *
   * Held in memory for the one request that runs the install; nothing is
   * stored. NULL when the module was not installed in this request.
   */
  private ?string $installSummary = NULL;

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly SoloThemeDetectionInterface $detection,
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly ?InlineBlockUsageInterface $inlineBlockUsage = NULL,
  ) {}

  /**
   * Renames Solo 1 classes in the inline CSS setting of Solo and sub-themes.
   *
   * Reads custom_code.inline_css, so it must run after the settings
   * migration. Only this theme-owned setting changes; theme files, Block
   * Class, Views, text formats and content change only through
   * drush solo:migrate-classes, which reports before it writes.
   *
   * @return array{renamed: int, review: int}
   *   Lines renamed, and items left for a person to check.
   *
   * @throws \RuntimeException
   *   When the class map cannot be read; nothing was changed.
   */
  public function renameInlineCssClasses(): array {
    // The class map is a data file read on each call, as the drush command
    // does; a broken map file throws here, before any write.
    $migrator = new StoredClassMigrator(
      SoloClassMap::migrator(),
      $this->configFactory,
      $this->entityTypeManager,
      $this->entityFieldManager,
      $this->detection,
      $this->database,
      $this->time,
      $this->inlineBlockUsage,
    );
    $rows = $migrator->inlineCss(TRUE);
    $renamed = count(array_filter($rows, static fn (array $row): bool => $row['note'] === ''));
    return ['renamed' => $renamed, 'review' => count($rows) - $renamed];
  }

  /**
   * Raises a stored popup login z-index that is below the sidebar menu layer.
   *
   * A value below the floor is set to the install default. A value at or
   * above the floor, a missing value and a non-numeric value are left alone.
   *
   * @return list<string>
   *   One "theme old-value" entry per theme changed.
   */
  public function raisePopupLoginZindex(): array {
    $changed = [];
    foreach (array_keys($this->detection->installedThemes()) as $theme) {
      $config = $this->configFactory->getEditable($theme . '.settings');
      if ($config->isNew()) {
        continue;
      }
      $value = $config->get('popup_login.z_index');
      if (is_numeric($value) && (int) $value < self::POPUP_LOGIN_Z_INDEX_FLOOR) {
        $config->set('popup_login.z_index', self::POPUP_LOGIN_Z_INDEX_DEFAULT)->save();
        $changed[] = $theme . ' ' . (int) $value;
      }
    }
    return $changed;
  }

  /**
   * Describes the result of renameInlineCssClasses() in one sentence.
   *
   * @param array{renamed: int, review: int} $result
   *   The result of renameInlineCssClasses().
   */
  public static function describeRename(array $result): string {
    $message = 'Solo inline CSS: ' . $result['renamed'] . ' line(s) renamed.';
    if ($result['review'] > 0) {
      $message .= ' ' . $result['review'] . ' item(s) to check by hand: run drush solo:migrate-classes <theme> --stored to list them.';
    }
    return $message;
  }

  /**
   * Describes the result of raisePopupLoginZindex() in one sentence.
   *
   * @param list<string> $changed
   *   The result of raisePopupLoginZindex().
   */
  public static function describeZindex(array $changed): string {
    return 'Solo popup login z-index raised to ' . self::POPUP_LOGIN_Z_INDEX_DEFAULT . ' where it was below ' . self::POPUP_LOGIN_Z_INDEX_FLOOR . ': ' . ($changed === [] ? 'none' : implode(', ', $changed)) . '.';
  }

  /**
   * Keeps the install-path summary for the update that triggered the install.
   *
   * @param string $summary
   *   The text Solo's post-update returns.
   */
  public function rememberInstallSummary(string $summary): void {
    $this->installSummary = $summary;
  }

  /**
   * Returns the install-path summary once, or NULL when there is none.
   */
  public function takeInstallSummary(): ?string {
    $summary = $this->installSummary;
    $this->installSummary = NULL;
    return $summary;
  }

}
