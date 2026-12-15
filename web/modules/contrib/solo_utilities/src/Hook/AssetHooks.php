<?php

declare(strict_types=1);

namespace Drupal\solo_utilities\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\solo_utilities\Asset\AssetAttacher;
use Drupal\solo_utilities\Css\ThemeLibraryRegistrar;
use Drupal\solo_utilities\Feature\MenuDebugNotice;
use Drupal\solo_utilities\Settings\SettingsReader;
use Drupal\solo_utilities\Theme\SoloThemeDetectionInterface;

/**
 * Routes asset hooks to the services that own them.
 *
 * @internal
 */
final class AssetHooks {

  /**
   * Data of the runtime stylesheet in the solo/theme-css-dynamic library.
   */
  private const DYNAMIC_STYLESHEET = 'public://solo/css/solo-css-dynamic.css';

  /**
   * Its weight: CSS_THEME (200) plus 999, after every other Solo stylesheet.
   *
   * Set in hook_css_alter() and not in the library, where Drupal 11.5
   * deprecates CSS weights; the alter runs after the library parser.
   */
  private const DYNAMIC_WEIGHT = 1199.0;

  public function __construct(
    private readonly ThemeLibraryRegistrar $registrar,
    private readonly AssetAttacher $attacher,
    private readonly SoloThemeDetectionInterface $themeDetection,
    private readonly MenuDebugNotice $menuDebugNotice,
    private readonly SettingsReader $settingsReader,
  ) {}

  /**
   * Implements hook_library_info_build().
   *
   * @return array<string, array<string, mixed>>
   *   Library definitions keyed by library name.
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild(): array {
    return $this->registrar->buildLibraries();
  }

  /**
   * Implements hook_css_alter().
   *
   * @param array<string, array<string, mixed>> $css
   *   The CSS assets keyed by data.
   */
  #[Hook('css_alter')]
  public function cssAlter(array &$css): void {
    $this->registrar->moveAfterThemes($css);
    if (isset($css[self::DYNAMIC_STYLESHEET])) {
      $css[self::DYNAMIC_STYLESHEET]['weight'] = self::DYNAMIC_WEIGHT;
    }
  }

  /**
   * Implements hook_page_attachments().
   *
   * @param array<mixed> $attachments
   *   The page attachments.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if (!$this->themeDetection->isActive()) {
      return;
    }
    $theme = $this->themeDetection->activeThemeName();
    $this->attacher->attachSettingLibraries($attachments, $theme);
    $this->attacher->attachGeneratedAssets($attachments, $theme);
    $this->menuDebugNotice->attach($attachments, $this->settingsReader->forTheme($theme));
  }

}
