<?php

namespace Drupal\Tests\domain_access\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\domain\Traits\DomainTestTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\domain_access\DomainAccessManagerInterface;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the "Add current domain" default on forms of any form mode.
 *
 * The node add page uses the default form mode. A site can also show the node
 * form through another form mode, for example "custom". The current domain
 * must be added to a new node there too.
 *
 * @group domain_access
 */
#[Group('domain_access')]
#[RunTestsInSeparateProcesses]
class DomainAccessFormModeDefaultValueTest extends KernelTestBase {

  use DomainTestTrait;
  use NodeCreationTrait;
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
    'domain',
    'domain_access',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installEntitySchema('node');
    $this->installEntitySchema('node_type');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(static::$modules);
    $this->container->get('entity_type.manager')->getStorage('node_type')
      ->create(['type' => 'article', 'name' => 'Article'])
      ->save();
    $this->container->get('module_handler')->loadInclude('domain_access', 'install');
    domain_access_install();

    // Keep user 1, who bypasses every access check, out of the way.
    $this->createUser();
    $this->setUpCurrentUser([], ['bypass node access']);
    $this->setBaseHostname();
    $this->domainCreateTestDomains(2);

    // Show the node form through a form mode other than "default".
    $definition = $this->container->get('entity_type.manager')->getDefinition('node');
    $definition->setFormClass('custom', $definition->getFormClass('default'));
  }

  /**
   * A new node shown in another form mode gets the current domain.
   */
  public function testNewNodeGetsTheCurrentDomain(): void {
    $domain = $this->activateSecondDomain();
    $node = Node::create(['type' => 'article']);

    $this->container->get('entity.form_builder')->getForm($node, 'custom');

    $this->assertSame([['target_id' => $domain->id()]], $node->get(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD)->getValue());
  }

  /**
   * An existing node shown in another form mode keeps its domains.
   */
  public function testExistingNodeKeepsItsDomains(): void {
    $domain = $this->activateSecondDomain();
    $other = array_values(array_filter(
      $this->getDomains(),
      fn ($candidate) => $candidate->id() !== $domain->id(),
    ))[0];
    $node = $this->createNode([
      'type' => 'article',
      DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD => [$other->id()],
    ]);

    $this->container->get('entity.form_builder')->getForm($node, 'custom');

    $this->assertSame([['target_id' => $other->id()]], $node->get(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD)->getValue());
  }

  /**
   * Sets the second test domain as the active one and returns it.
   *
   * @return \Drupal\domain\DomainInterface
   *   The active domain.
   */
  protected function activateSecondDomain() {
    $domain = array_values($this->getDomains())[1];
    $this->container->get('domain.negotiation_context')->setDomain($domain);
    return $domain;
  }

}
