<?php

declare(strict_types=1);

namespace Drupal\solo_utilities\Feature;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\block\BlockInterface;
use Drupal\solo_utilities\Context\RequestContext;
use Drupal\solo_utilities\Settings\BoundThemeSettings;
use Drupal\solo_utilities\Theme\SoloThemeDetectionInterface;

/**
 * Prepares block templates: logo, logo text, menu region and page title flag.
 *
 * @internal
 */
final class BlockBranding {

  public function __construct(
    private readonly RequestContext $requestContext,
    private readonly SoloThemeDetectionInterface $themeDetection,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Fills the block template variables.
   *
   * @param array<mixed> $variables
   *   The block template variables.
   * @param \Drupal\solo_utilities\Settings\BoundThemeSettings $settings
   *   The active theme's settings.
   */
  public function preprocess(array &$variables, BoundThemeSettings $settings): void {
    $cache = CacheableMetadata::createFromRenderArray($variables)->addCacheableDependency($settings);
    if (($variables['plugin_id'] ?? NULL) === 'page_title_block') {
      $variables['has_page_title'] = !empty($this->requestContext->pageTitle());
      $cache->addCacheContexts([RequestContext::CACHE_CONTEXT_ROUTE]);
    }

    if (($variables['base_plugin_id'] ?? NULL) === 'system_branding_block' && is_string($variables['site_logo'] ?? NULL)) {
      // The logo file's real size, so the <img> reserves its space. The URL
      // comes from the theme settings already added as a dependency above.
      $size = $this->logoSize($variables['site_logo']);
      $variables['logo_width'] = $size['width'] ?? NULL;
      $variables['logo_height'] = $size['height'] ?? NULL;
    }

    // A block placed by Layout Builder has no id; an id can also be an array.
    $id = $variables['elements']['#id'] ?? NULL;
    $block = is_string($id) && $id !== '' ? $this->entityTypeManager->getStorage('block')->load($id) : NULL;
    if ($block instanceof BlockInterface) {
      if (($variables['base_plugin_id'] ?? NULL) === 'system_menu_block') {
        $variables['content']['#attributes']['region'] = $block->getRegion();
      }
      $variables['logo_default'] = $this->logoDefault($settings);
      $variables['logo_alt'] = $settings->get('header.logo_alt') ?: 'Home';
      $cache->addCacheTags(['config:system.theme']);
    }
    $cache->applyTo($variables);
  }

  /**
   * Reads the intrinsic size of a local logo file from its URL.
   *
   * A raster file is read with getimagesize(); an SVG from the width/height
   * or viewBox of its root element (regex only, no XML parser). Only a file
   * inside the Drupal root is read.
   *
   * @param string $url
   *   A root-relative URL such as `/sites/default/files/logo.png`.
   *
   * @return array{width: int, height: int}|null
   *   The size in pixels, or NULL when it cannot be read (the markup then
   *   carries no size attributes, as before).
   */
  public function logoSize(string $url): ?array {
    if (!defined('DRUPAL_ROOT') || parse_url($url, PHP_URL_HOST) !== NULL) {
      return NULL;
    }
    $path = parse_url($url, PHP_URL_PATH);
    $root = realpath(DRUPAL_ROOT);
    if (!is_string($path) || !str_starts_with($path, '/') || $root === FALSE) {
      return NULL;
    }
    // A site in a subdirectory serves /sub/sites/...; the file is at
    // DRUPAL_ROOT/sites/....
    $base = function_exists('base_path') ? base_path() : '/';
    if ($base !== '/' && str_starts_with($path, $base)) {
      $path = '/' . substr($path, strlen($base));
    }
    $path = rawurldecode($path);
    // realpath() throws on a NUL byte; such a path is never a real logo.
    if (str_contains($path, "\0")) {
      return NULL;
    }
    $file = realpath($root . $path);
    if ($file === FALSE || !str_starts_with($file, $root . '/') || !is_file($file)) {
      return NULL;
    }
    if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'svg') {
      $head = (string) file_get_contents($file, FALSE, NULL, 0, 8192);
      if (!preg_match('/<svg\b[^>]*>/is', $head, $tag)) {
        return NULL;
      }
      $width = preg_match('/\swidth\s*=\s*["\']\s*([0-9.]+)(?:px)?\s*["\']/i', $tag[0], $w) ? (float) $w[1] : 0.0;
      $height = preg_match('/\sheight\s*=\s*["\']\s*([0-9.]+)(?:px)?\s*["\']/i', $tag[0], $h) ? (float) $h[1] : 0.0;
      if (($width <= 0 || $height <= 0) && preg_match('/\sviewBox\s*=\s*["\']\s*-?[0-9.]+[\s,]+-?[0-9.]+[\s,]+([0-9.]+)[\s,]+([0-9.]+)\s*["\']/i', $tag[0], $v)) {
        [$width, $height] = [(float) $v[1], (float) $v[2]];
      }
    }
    else {
      $info = @getimagesize($file);
      [$width, $height] = $info === FALSE ? [0.0, 0.0] : [(float) $info[0], (float) $info[1]];
    }
    // An absurd SVG width or height (INF) cannot become an int; no size.
    if (!is_finite($width) || !is_finite($height) || $width > 100000 || $height > 100000) {
      return NULL;
    }
    $width = (int) round($width);
    $height = (int) round($height);
    return $width > 0 && $height > 0 ? ['width' => $width, 'height' => $height] : NULL;
  }

  /**
   * Whether the shipped logo is drawn: only by Solo itself as the default theme.
   *
   * A sub-theme never gets it. The caller must carry config:system.theme.
   *
   * @param \Drupal\solo_utilities\Settings\BoundThemeSettings $settings
   *   The active theme's settings.
   *
   * @return int
   *   1 or 0, as the templates compare it with 1.
   */
  public function logoDefault(BoundThemeSettings $settings): int {
    $is_solo_default = $settings->themeName() === 'solo' && $this->themeDetection->defaultThemeName() === 'solo';
    return $is_solo_default && $settings->get('logo.use_default') == 1 ? 1 : 0;
  }

}
