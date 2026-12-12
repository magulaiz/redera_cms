<?php

namespace Drupal\Tests\domain_alias\Kernel;

use Drupal\domain_alias\DomainAliasStorage;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests saves, access, lookups and validation of domain aliases.
 *
 * @group domain_alias
 */
#[Group('domain_alias')]
#[RunTestsInSeparateProcesses]
class DomainAliasIntegrityTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['domain', 'domain_alias', 'system', 'user', 'field', 'options'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'user', 'domain', 'domain_alias']);
    $this->createDomain('one', 'one.example.com', TRUE);
    $this->createDomain('two', 'two.example.com');
    $this->createAlias('one_local', 'one', 'one.local', 'local');
    $this->createAlias('two_local', 'two', 'two.local', 'local');
  }

  /**
   * Creates and saves a domain.
   */
  protected function createDomain(string $id, string $hostname, bool $is_default = FALSE): void {
    $this->container->get('entity_type.manager')->getStorage('domain')->create([
      'id' => $id,
      'hostname' => $hostname,
      'name' => $hostname,
      'scheme' => 'http',
      'status' => 1,
      'weight' => 0,
      'is_default' => $is_default,
    ])->save();
  }

  /**
   * Creates and saves an alias.
   */
  protected function createAlias(string $id, string $domain_id, string $pattern, string $environment): void {
    $this->container->get('entity_type.manager')->getStorage('domain_alias')->create([
      'id' => $id,
      'domain_id' => $domain_id,
      'pattern' => $pattern,
      'redirect' => 0,
      'environment' => $environment,
    ])->save();
  }

  /**
   * Negotiates the domain of a request to the given URL.
   */
  protected function visit(string $url): void {
    $request = Request::create($url);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
    $this->container->get('domain.negotiator')->getActiveDomain(TRUE);
  }

  /**
   * Reads the hostname a domain has in configuration.
   */
  protected function getStoredHostname(string $id): string {
    return $this->container->get('config.storage')->read('domain.record.' . $id)['hostname'];
  }

  /**
   * Tests that an environment alias hostname is never saved into a domain.
   */
  public function testAliasHostnameIsNotSaved(): void {
    $this->visit('http://one.local/');
    $storage = $this->container->get('entity_type.manager')->getStorage('domain');

    // Saving another property keeps the registered hostname.
    $two = $storage->load('two');
    $this->assertSame('two.local', $two->getHostname());
    $two->set('name', 'Two renamed')->save();
    $this->assertSame('two.example.com', $this->getStoredHostname('two'));

    // So does the previous default when another domain becomes the default.
    $storage->load('two')->saveDefault();
    $this->assertSame('one.example.com', $this->getStoredHostname('one'));
    $this->assertSame('two.example.com', $this->getStoredHostname('two'));

    // A hostname that was changed is saved.
    $two = $storage->load('two');
    $two->setHostname('new.example.com');
    $two->save();
    $this->assertSame('new.example.com', $this->getStoredHostname('two'));
    // And kept when the same object is saved again.
    $two->set('name', 'Two again')->save();
    $this->assertSame('new.example.com', $this->getStoredHostname('two'));
  }

  /**
   * Tests the alias permissions of the administrators of a domain.
   */
  public function testAssignedAliasPermissions(): void {
    $alias = $this->container->get('entity_type.manager')->getStorage('domain_alias')->load('one_local');
    $this->assertSame('one', $alias->getDomain()?->id());

    $this->createUser([], 'root');
    $editor = $this->createUser(['edit domain aliases', 'view domain aliases']);
    $editor->set('field_domain_admin', ['one'])->save();
    $result = $alias->access('update', $editor, TRUE);
    $this->assertTrue($result->isAllowed());
    $this->assertInstanceOf(CacheableDependencyInterface::class, $result);
    $this->assertContains('user', $result->getCacheContexts());
    $this->assertContains('user:' . $editor->id(), $result->getCacheTags());
    $this->assertTrue($alias->access('view', $editor));
    $this->assertFalse($alias->access('delete', $editor));
    // Not an administrator of domain two.
    $other = $this->container->get('entity_type.manager')->getStorage('domain_alias')->load('two_local');
    $this->assertFalse($other->access('update', $editor));
  }

  /**
   * Tests that resolving a hostname costs one alias lookup.
   */
  public function testOneLookupPerHostname(): void {
    $entity_type = $this->container->get('entity_type.manager')->getDefinition('domain_alias');
    $counting = new class(
      $entity_type,
      $this->container->get('config.factory'),
      $this->container->get('uuid'),
      $this->container->get('language_manager'),
      $this->container->get('entity.memory_cache'),
    ) extends DomainAliasStorage {

      /**
       * The number of property lookups.
       */
      public int $calls = 0;

      /**
       * {@inheritdoc}
       */
      public function loadByProperties(array $values = []) {
        $this->calls++;
        return parent::loadByProperties($values);
      }

      /**
       * Sets the request stack, as the storage factory does.
       */
      public function useRequestStack($request_stack): void {
        $this->setRequestStack($request_stack);
      }

    };
    $counting->useRequestStack($this->container->get('request_stack'));
    $this->assertNull($counting->loadByHostname('www.shop.example.co.uk'));
    $this->assertSame(1, $counting->calls);

    // Patterns keep their priority: the exact pattern wins over a wildcard.
    $this->createAlias('any_one', 'two', '*.one.local', 'local');
    $this->createAlias('exact_one', 'one', 'a.one.local', 'local');
    $this->assertSame('exact_one', $counting->loadByHostname('a.one.local')?->id());
    $this->assertSame('any_one', $counting->loadByHostname('b.one.local')?->id());
  }

  /**
   * Tests that alias changes clear the page cache.
   */
  public function testAliasChangeClearsPageCache(): void {
    $checksums = $this->container->get('cache_tags.invalidator.checksum');
    $checksum = $checksums->getCurrentChecksum(['http_response']);
    $alias = $this->container->get('entity_type.manager')->getStorage('domain_alias')->load('one_local');
    $alias->set('redirect', 301)->save();
    $this->assertFalse($checksums->isValid($checksum, ['http_response']));
    $checksum = $checksums->getCurrentChecksum(['http_response']);
    $alias->delete();
    $this->assertFalse($checksums->isValid($checksum, ['http_response']));
  }

  /**
   * Tests that an alias port is a number from 1 to 65535, or a wildcard.
   */
  public function testAliasPortValidation(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('domain_alias');
    foreach ([
      'example.com:1e3' => FALSE,
      'example.com:-1' => FALSE,
      'example.com:8.5' => FALSE,
      'example.com:8080' => TRUE,
      'example.com:*' => TRUE,
    ] as $pattern => $valid) {
      $alias = $storage->create([
        'id' => 'port_test',
        'domain_id' => 'one',
        'pattern' => $pattern,
        'redirect' => 0,
        'environment' => 'default',
      ]);
      $violations = $this->container->get('config.typed')
        ->createFromNameAndData($alias->getConfigDependencyName(), $alias->toArray())
        ->validate();
      $this->assertSame($valid, count($violations) === 0, $pattern);
    }
  }

}
