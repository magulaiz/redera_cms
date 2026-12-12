<?php

namespace Drupal\Tests\domain_content\Kernel;

use Drupal\domain_access\DomainAccessManagerInterface;
use Drupal\domain_content\Controller\DomainContentController;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\domain\Traits\DomainTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the cacheability of the domain content overview pages.
 *
 * @group domain_content
 */
#[Group('domain_content')]
#[RunTestsInSeparateProcesses]
class DomainContentCacheabilityTest extends KernelTestBase {

  use DomainTestTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'field',
    'filter',
    'text',
    'user',
    'node',
    'options',
    'domain',
    'domain_access',
  ];

  /**
   * Tests that the lists vary per user and follow the counts.
   *
   * The rows show only the user's domains, so two editors with the same
   * roles see different lists, and the counts change with the content.
   */
  public function testListCacheability(): void {
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installEntitySchema('node');
    $this->installConfig(static::$modules);
    $this->container->get('module_handler')->loadInclude('domain_access', 'install');
    domain_access_install();
    $this->createUser();
    $this->setBaseHostname();
    $this->domainCreateTestDomains(2);
    $domain_ids = array_keys($this->container->get('entity_type.manager')->getStorage('domain')->loadMultipleSorted());

    $here = $this->createUser(['publish to any assigned domain', 'assign domain editors']);
    $here->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$domain_ids[0]])->save();
    $elsewhere = $this->createUser(['publish to any assigned domain', 'assign domain editors']);
    $elsewhere->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$domain_ids[1]])->save();

    foreach (['contentList' => 'node_list', 'editorsList' => 'user_list'] as $method => $list_tag) {
      $builds = [];
      foreach ([$here, $elsewhere] as $user) {
        $this->setCurrentUser($user);
        $builds[] = DomainContentController::create($this->container)->$method();
      }
      // Same roles, other domains: another list, so another cache variation.
      $this->assertNotEquals($builds[0]['#rows'], $builds[1]['#rows']);
      foreach ([$here, $elsewhere] as $index => $user) {
        $build = $builds[$index];
        $this->assertContains('user', $build['#cache']['contexts']);
        $this->assertContains('user:' . $user->id(), $build['#cache']['tags']);
        $this->assertContains('config:domain_list', $build['#cache']['tags']);
        $this->assertContains($list_tag, $build['#cache']['tags']);
      }
    }
  }

}
