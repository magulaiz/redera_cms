<?php

declare(strict_types=1);

namespace Drupal\paragraphs_bundles\Service\Css;

use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Builds the per-paragraph dynamic CSS string.
 *
 * In v1 the same logic lived inline in `paragraph--*.html.twig`:
 * an eight-key map (pb-bg / pb-bg-h / pb-br / pb-br-h / pb-tx / pb-tx-h /
 * pb-lk / pb-lk-h) was rendered onto the inner wrapper as
 * `style="--pb-bg:rgba(...);"`.
 *
 * v2 collects the same values in PHP, scopes them to the paragraph's
 * outer id, and emits an un-layered CSS block. That id is derived, not
 * looked up: `pb-{slug}-{id}` for every bundle, where v1 had thirty
 * bespoke patterns (`pb__nf-`, `pb__caro-wrap-`, `pb__slide-wrap-`, …).
 * One rule, so the same builder works uniformly for every paragraph
 * type and cannot disagree with what the template rendered.
 */
interface PbDynamicCssBuilderInterface {

  /**
   * Build the CSS source for a single paragraph.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph entity.
   *
   * @return string
   *   CSS source ready to write to disk. Empty string when the
   *   paragraph has no display values that need a per-paragraph file.
   */
  public function build(ParagraphInterface $paragraph): string;

  /**
   * Build the CSS source for a pb_content node page background.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node entity.
   *
   * @return string
   *   CSS source scoped to `.pb-content[data-pb-node="{id}"]`. Empty when
   *   no background is set.
   */
  public function buildForNode(NodeInterface $node): string;

}
