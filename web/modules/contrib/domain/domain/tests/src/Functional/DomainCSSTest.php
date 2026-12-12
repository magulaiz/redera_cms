<?php

namespace Drupal\Tests\domain\Functional;

use Drupal\Component\Utility\Html;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the domain CSS configuration.
 *
 * @group domain
 */
#[Group('domain')]
#[RunTestsInSeparateProcesses]
class DomainCSSTest extends DomainTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['domain'];

  /**
   * Tests the handling of an inbound request.
   */
  public function testDomainNegotiator() {
    // No domains should exist.
    $this->domainTableIsEmpty();

    // Create four new domains programmatically.
    $this->domainCreateTestDomains(4);

    // Test the response of the default home page.
    foreach ($this->getDomains() as $domain) {
      $this->drupalGet($domain->getPath());
      $selector = 'body.' . Html::getClass($domain->id() . '-class');
      $this->assertSession()->elementNotExists('css', $selector);
    }
    // Set the css classes.
    $config = $this->config('domain.settings');
    $config->set('css_classes', '[domain:machine-name]-class')->save();

    // Test the response of the default home page.
    foreach ($this->getDomains() as $domain) {
      // The render cache trips up this test. In production, it may be
      // necessary to add the domain cache context. See README.md.
      drupal_flush_all_caches();
      $this->drupalGet($domain->getPath());
      $selector = 'body.' . Html::getClass($domain->id() . '-class');
      $this->assertSession()->elementExists('css', $selector);
    }

    // Set the css classes.
    $config = $this->config('domain.settings');
    $config->set('css_classes', '[domain:machine-name]-class [domain:name]-class')->save();
    // Test the response of the default home page.
    foreach ($this->getDomains() as $domain) {
      // The render cache trips up this test. In production, it may be
      // necessary to add the domain cache context. See README.md.
      drupal_flush_all_caches();
      $this->drupalGet($domain->getPath());
      $selector = 'body.' . Html::getClass($domain->id() . '-class')
        . '.' . Html::getClass($domain->label() . '-class');
      $this->assertSession()->elementExists('css', $selector);
    }

  }

}
