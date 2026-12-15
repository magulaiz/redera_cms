<?php

declare(strict_types=1);

namespace Drupal\paragraph_bundle_content\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Template\Attribute;
use Drupal\node\NodeInterface;
use Drupal\paragraphs_bundles\Service\Css\PbCssFileManagerInterface;
use Drupal\paragraphs_bundles\Service\Css\PbDynamicCssBuilder;

/**
 * Preprocess hook — exposes pb_content node dynamic library to Twig.
 */
final class PbcPreprocessHook {

  public function __construct(
    private readonly PbCssFileManagerInterface $cssFiles,
  ) {}

  /**
   * Implements hook_preprocess_node().
   *
   * @param array<string, mixed> $variables
   *   Render variables (passed by reference by the dispatcher).
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    $node = $variables['node'] ?? NULL;
    if (!$node instanceof NodeInterface || $node->bundle() !== 'pb_content') {
      return;
    }
    $slug = PbDynamicCssBuilder::NODE_PB_CONTENT_SLUG;
    $id = (int) $node->id();
    $variables['pb_dynamic_library'] = $this->cssFiles->exists($slug, $id)
      ? 'paragraphs_bundles/dynamic--' . $slug . '-' . $id
      : NULL;
    // The dynamic CSS (Content Background) is scoped to this attribute. Set
    // in preprocess, not only in the template, so a theme's node template
    // override that prints `attributes` keeps it.
    $this->setScopeAttribute($variables, (string) $id);
  }

  /**
   * Sets the PB scope attribute on the node wrapper.
   *
   * @param array<string, mixed> $variables
   *   Node preprocess variables (by reference).
   * @param string $value
   *   The node id the dynamic CSS selector matches.
   */
  private function setScopeAttribute(array &$variables, string $value): void {
    $name = PbDynamicCssBuilder::NODE_SCOPE_ATTRIBUTE;
    $attributes = $variables['attributes'] ?? NULL;
    if ($attributes instanceof Attribute) {
      $attributes->setAttribute($name, $value);
      return;
    }
    if (!is_array($attributes)) {
      $attributes = [];
    }
    $attributes[$name] = $value;
    $variables['attributes'] = $attributes;
  }

}
