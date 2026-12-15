<?php

declare(strict_types=1);

namespace Drupal\Tests\paragraphs_bundles\Kernel;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\Display\EntityDisplayInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\paragraph_bundle_content\Hook\PbcPreprocessHook;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\paragraphs_bundles\Hook\PbPreprocessHook;
use Drupal\paragraphs_bundles\Service\Css\PbDynamicCssBuilder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Display settings apply to copied paragraph types and to PB Content nodes.
 *
 * Regression for https://www.drupal.org/node/3642041. On 2.1.0:
 * - a copy of a PB paragraph type (same pb_display_* fields, new machine name)
 *   got its dynamic CSS file written on save, but rendered with the fallback
 *   id `pb-default-N`, no display classes and no library, because preprocess
 *   only served bundles shipped in a PB module's config/optional;
 * - a pb_content node's Content Background CSS targeted `#node-N`, and no
 *   element carried that id. It now targets
 *   `.pb-content[data-pb-node="N"]`, set in preprocess.
 *
 * Red proof expected at the release gate: revert PbPreprocessHook's
 * isStyledBundle() to the shipped-bundle check and the first test fails on
 * the DOM id; drop setScopeAttribute() from PbcPreprocessHook and the last
 * test fails on the rendered attribute.
 */
#[Group('paragraphs_bundles')]
#[RunTestsInSeparateProcesses]
final class PbCopiedBundleStylingTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'file',
    'image',
    'link',
    'options',
    'views',
    'media',
    'media_library',
    'block',
    'block_content',
    'menu_ui',
    'node',
    'entity_reference_revisions',
    'paragraphs',
    'field_group',
    'paragraphs_bundles',
    'paragraph_bundle_content',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installEntitySchema('block_content');
    $this->installEntitySchema('media');
    $this->installConfig(['system']);
    $this->container->get('config.installer')->installOptionalConfig();
  }

  /**
   * A copied PB paragraph type renders with PB's id, classes and CSS.
   */
  public function testCopiedParagraphTypeIsStyled(): void {
    $this->copyParagraphType('simple_bundle', 'simple_bundle_copy');

    $paragraph = Paragraph::create([
      'type' => 'simple_bundle_copy',
      'pb_display_bg' => '#ff0000',
      'pb_display_padding' => 'pb__padding_large',
      'pb_display_shadow' => 'pb__card_4',
    ]);
    $paragraph->save();

    $slug = $this->container->get('paragraphs_bundles.bundle_slugger')
      ->slugify('simple_bundle_copy');
    $id = (int) $paragraph->id();
    $this->assertTrue(
      $this->container->get('paragraphs_bundles.css.file_manager')->exists($slug, $id),
      'Saving the copy writes its dynamic CSS file.',
    );

    // The 'default' view mode, as a paragraphs field renders it; it is what
    // selects PB's paragraph--default template for a copied type.
    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('paragraph')
      ->view($paragraph, 'default');
    $html = (string) $this->container->get('renderer')->renderRoot($build);

    $this->assertStringContainsString(
      'id="' . PbDynamicCssBuilder::outerElementId($slug, $id) . '"',
      $html,
      'The copy carries the DOM id its CSS file targets.',
    );
    $this->assertStringNotContainsString('id="pb-default-' . $id . '"', $html);

    $expected = $this->container->get('paragraphs_bundles.display_class_resolver')
      ->innerClasses($paragraph);
    $this->assertNotSame([], $expected);
    foreach ($expected as $class) {
      $this->assertStringContainsString($class, $html);
    }

    $this->assertContains(
      'paragraphs_bundles/dynamic--' . $slug . '-' . $id,
      $build['#attached']['library'] ?? [],
      'The copy attaches its dynamic CSS library.',
    );
  }

  /**
   * A paragraph type without PB display fields gets no PB display variables.
   */
  public function testTypeWithoutDisplayFieldsIsNotStyled(): void {
    ParagraphsType::create(['id' => 'plain_text', 'label' => 'Plain text'])->save();
    $paragraph = Paragraph::create(['type' => 'plain_text']);
    $paragraph->save();

    $variables = ['paragraph' => $paragraph, 'attributes' => []];
    $this->container->get(PbPreprocessHook::class)
      ->preprocessParagraph($variables);

    $this->assertArrayNotHasKey('pb_paragraph_id', $variables);
    $this->assertArrayNotHasKey('pb_dynamic_library', $variables);
  }

  /**
   * The rendered PB Content article matches its background CSS selector.
   *
   * Ties both ends together: the selector buildForNode() writes, and the
   * markup the module's node template prints for the same node.
   */
  public function testContentBackgroundTargetsTheArticle(): void {
    $node = Node::create([
      'type' => 'pb_content',
      'title' => 'Background',
      'pb_display_content_bg' => '#00ff00',
    ]);
    $node->save();
    $node_id = (int) $node->id();

    $css = $this->container->get('paragraphs_bundles.css.dynamic_builder')
      ->buildForNode($node);
    $selector = PbDynamicCssBuilder::nodeScopeSelector($node_id);
    $this->assertStringContainsString($selector . ' {', $css);

    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('node')
      ->view($node, 'full');
    $html = (string) $this->container->get('renderer')->renderRoot($build);

    $dom = Html::load($html);
    $matches = (new \DOMXPath($dom))->query(sprintf(
      '//*[contains(concat(" ", normalize-space(@class), " "), " pb-content ") and @%s="%d"]',
      PbDynamicCssBuilder::NODE_SCOPE_ATTRIBUTE,
      $node_id,
    ));
    $this->assertNotFalse($matches);
    $this->assertSame(1, $matches->length, 'Exactly one element matches the background selector.');
    $this->assertContains(
      'paragraphs_bundles/dynamic--' . PbDynamicCssBuilder::NODE_PB_CONTENT_SLUG . '-' . $node_id,
      $build['#attached']['library'] ?? [],
      'The node attaches its dynamic CSS library.',
    );

    // A theme-set id no longer matters: the scope is PB's own attribute.
    $variables = ['node' => $node, 'attributes' => ['id' => 'theme-id']];
    $this->container->get(PbcPreprocessHook::class)->preprocessNode($variables);
    $this->assertSame('theme-id', $variables['attributes']['id']);
    $this->assertSame(
      (string) $node_id,
      $variables['attributes'][PbDynamicCssBuilder::NODE_SCOPE_ATTRIBUTE] ?? NULL,
    );
  }

  /**
   * Copies a paragraph type with its fields and displays.
   *
   * Same result as a site builder's clone: the fields and displays of the
   * source under a new machine name.
   *
   * @param string $source
   *   Source bundle.
   * @param string $target
   *   New bundle machine name.
   */
  private function copyParagraphType(string $source, string $target): void {
    $etm = $this->container->get('entity_type.manager');
    $type = ParagraphsType::load($source);
    $this->assertNotNull($type);
    $copy = $type->createDuplicate();
    $copy->set('id', $target);
    $copy->save();

    $fields = $etm->getStorage('field_config')
      ->loadByProperties(['entity_type' => 'paragraph', 'bundle' => $source]);
    $this->assertNotEmpty($fields);
    foreach ($fields as $field) {
      $field->createDuplicate()->set('bundle', $target)->save();
    }
    foreach (['entity_form_display', 'entity_view_display'] as $display_type) {
      $displays = $etm->getStorage($display_type)
        ->loadByProperties(['targetEntityType' => 'paragraph', 'bundle' => $source]);
      foreach ($displays as $display) {
        assert($display instanceof EntityDisplayInterface);
        $duplicate = $display->createDuplicate();
        assert($duplicate instanceof EntityDisplayInterface);
        $duplicate->set('bundle', $target);
        $duplicate->set('id', 'paragraph.' . $target . '.' . $display->getMode());
        $duplicate->save();
      }
    }
  }

}
