<?php

declare(strict_types=1);

namespace Drupal\Tests\solo\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Menu links keep the Target saved on them (issue #3645433).
 *
 * WHY THIS EXISTS
 * Every Solo menu template used to force target="_blank" and the "(opens in
 * new tab)" announcement onto any external link, so a link saved with Target
 * "Same window" (_self) still opened a new tab. The saved Target now wins; an
 * external link with no saved Target keeps opening a new tab, as before.
 *
 * Each case renders one custom menu through a different Solo menu template:
 * the four a site can assign in Global Site Settings, the default template,
 * and the region templates for Primary Menu, Primary Sidebar Menu and
 * Sidebar First.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 *
 * @group solo
 */
#[Group('solo')]
#[RunTestsInSeparateProcesses]
class MenuLinkTargetTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'block',
    'user',
    'views',
    'menu_link_content',
    'menu_ui',
    'solo_utilities',
  ];

  /**
   * Templates a site can assign to a menu, keyed by template file name.
   */
  private const ASSIGNABLE = [
    'menu--responsive-menu-template-hover.html.twig',
    'menu--responsive-menu-template-click.html.twig',
    'menu--primary-sidebar-menu-template-hover.html.twig',
    'menu--primary-sidebar-menu-template-click.html.twig',
  ];

  /**
   * Regions whose own Solo menu template renders the menu.
   */
  private const REGIONS = [
    'primary_menu',
    'primary_sidebar_menu',
    'sidebar_first',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('theme_installer')->install(['solo']);
    $this->config('system.theme')->set('default', 'solo')->save();

    $this->container->get('entity_type.manager')->getStorage('menu')->create([
      'id' => 'target-probe',
      'label' => 'Target probe',
    ])->save();
    $links = $this->container->get('entity_type.manager')->getStorage('menu_link_content');
    $parent = $links->create([
      'title' => 'Parent same window',
      'link' => ['uri' => 'https://example.com/parent', 'options' => ['attributes' => ['target' => '_self']]],
      'menu_name' => 'target-probe',
      'expanded' => TRUE,
      'weight' => 0,
    ]);
    $parent->save();
    $links->create([
      'title' => 'Child',
      'link' => ['uri' => 'internal:/'],
      'menu_name' => 'target-probe',
      'parent' => 'menu_link_content:' . $parent->uuid(),
    ])->save();
    $rows = [
      ['Same window', 'https://example.com/self', ['attributes' => ['target' => '_self']]],
      ['New window', 'https://example.com/blank', ['attributes' => ['target' => '_blank']]],
      ['No target', 'https://example.com/none', []],
    ];
    foreach ($rows as $weight => [$title, $uri, $options]) {
      $links->create([
        'title' => $title,
        'link' => ['uri' => $uri, 'options' => $options],
        'menu_name' => 'target-probe',
        'weight' => $weight + 1,
      ])->save();
    }
  }

  /**
   * The saved Target is rendered by every Solo menu template.
   */
  public function testSavedTargetIsRespected(): void {
    foreach (self::ASSIGNABLE as $template) {
      $this->config('solo.settings')->set('menus.template_assignments.target-probe', [
        'template' => $template,
        'menu_name' => '',
        'menu_id' => 'target-probe',
      ])->save();
      $block = $this->drupalPlaceBlock('system_menu_block:target-probe', ['region' => 'bottom_first']);
      $this->assertTargets($template);
      $block->delete();
    }

    $this->config('solo.settings')->clear('menus.template_assignments.target-probe')->save();
    $block = $this->drupalPlaceBlock('system_menu_block:target-probe', ['region' => 'bottom_first']);
    $this->assertTargets('menu.html.twig');
    $block->delete();

    foreach (self::REGIONS as $region) {
      $block = $this->drupalPlaceBlock('system_menu_block:target-probe', ['region' => $region]);
      $this->assertTargets('region ' . $region);
      $block->delete();
    }
  }

  /**
   * Loads the front page and checks the probe menu's links.
   *
   * @param string $case
   *   Names the template or region in failure messages.
   */
  private function assertTargets(string $case): void {
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $expected = [
      'https://example.com/self' => ['_self', FALSE],
      'https://example.com/blank' => ['_blank', TRUE],
      'https://example.com/none' => ['_blank', TRUE],
      'https://example.com/parent' => ['_self', FALSE],
    ];
    foreach ($expected as $href => [$target, $announced]) {
      $link = $this->getSession()->getPage()->find('css', '.menu--target-probe a[href="' . $href . '"]');
      $this->assertNotNull($link, sprintf('%s: link %s is rendered.', $case, $href));
      $this->assertSame($target, $link->getAttribute('target'), sprintf('%s: target of %s.', $case, $href));
      $this->assertSame(1, $this->countRawAttribute($href, 'target'), sprintf('%s: %s has one target attribute.', $case, $href));
      if ($announced) {
        $this->assertStringContainsString('(opens in new tab)', $link->getText(), sprintf('%s: %s announces the new tab.', $case, $href));
        $this->assertStringContainsString('noopener', (string) $link->getAttribute('rel'), sprintf('%s: %s has rel noopener.', $case, $href));
      }
      else {
        $this->assertStringNotContainsString('(opens in new tab)', $link->getText(), sprintf('%s: %s does not announce a new tab.', $case, $href));
      }
    }
  }

  /**
   * Counts an attribute in a link's opening tag in the raw response body.
   *
   * The parsed DOM keeps only the first of a repeated attribute, so a
   * duplicate is visible only in the HTML the server sent.
   *
   * @param string $href
   *   The link's href.
   * @param string $attribute
   *   The attribute name.
   */
  private function countRawAttribute(string $href, string $attribute): int {
    $body = $this->getSession()->getPage()->getContent();
    $this->assertSame(1, preg_match('#<a\\s[^>]*href="' . preg_quote($href, '#') . '"[^>]*>#', $body, $match), sprintf('One opening tag links to %s.', $href));
    return preg_match_all('#\\s' . preg_quote($attribute, '#') . '=#', $match[0]);
  }

}
