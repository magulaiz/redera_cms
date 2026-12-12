<?php

namespace Drupal\Tests\domain\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Url;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests the cacheability of domain output and the cache tags it clears.
 *
 * @group domain
 */
#[Group('domain')]
#[RunTestsInSeparateProcesses]
class DomainCacheabilityTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['domain', 'user', 'system', 'field', 'options'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'user', 'domain']);
    $storage = $this->container->get('entity_type.manager')->getStorage('domain');
    $storage->create([
      'id' => 'one',
      'hostname' => 'one.example.com',
      'name' => 'One',
      'scheme' => 'http',
      'is_default' => TRUE,
      'weight' => 1,
    ])->save();
    $storage->create([
      'id' => 'two',
      'hostname' => 'two.example.com',
      'name' => 'Two',
      'scheme' => 'variable',
      'weight' => 2,
    ])->save();
  }

  /**
   * Makes the domain of the given URL the active one.
   */
  protected function enter(string $url): void {
    $request = Request::create($url);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $stack = $this->container->get('request_stack');
    while ($stack->getCurrentRequest()) {
      $stack->pop();
    }
    $stack->push($request);
    $this->container->get('domain.negotiator')->getActiveDomain(TRUE);
  }

  /**
   * Replaces a token and returns the cache contexts it added.
   */
  protected function getTokenContexts(string $token, string $expected): array {
    $metadata = new BubbleableMetadata();
    $value = $this->container->get('token')->replace($token, [], [], $metadata);
    $this->assertSame($expected, $value);
    return $metadata->getCacheContexts();
  }

  /**
   * Tests the cache contexts of the domain tokens.
   */
  public function testTokenContexts(): void {
    $this->enter('http://one.example.com/about');
    // The URL is the current page's.
    $this->assertContains('url', $this->getTokenContexts('[current-domain:url]', 'http://one.example.com/about'));
    // Every current-domain token depends on the negotiated domain.
    $this->assertContains('domain', $this->getTokenContexts('[current-domain:name]', 'One'));
    // The default domain does not depend on the request.
    $this->assertNotContains('domain', $this->getTokenContexts('[default-domain:name]', 'One'));

    // A "variable" scheme follows the request.
    $this->enter('https://two.example.com/');
    $this->assertContains('url.site', $this->getTokenContexts('[current-domain:scheme]', 'https://'));
    $this->assertContains('url.site', $this->getTokenContexts('[current-domain:path]', 'https://two.example.com/'));
  }

  /**
   * Tests that a link to a "variable" scheme domain varies by request scheme.
   */
  public function testVariableSchemeLinkContexts(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('domain');
    $this->enter('https://one.example.com/');
    $generated = Url::fromRoute('<front>', [], ['domain' => $storage->load('two')])->toString(TRUE);
    $this->assertStringStartsWith('https://two.example.com', $generated->getGeneratedUrl());
    $this->assertContains('url.site', $generated->getCacheContexts());

    // A fixed scheme does not need it.
    $generated = Url::fromRoute('<front>', [], ['domain' => $storage->load('one')])->toString(TRUE);
    $this->assertNotContains('url.site', $generated->getCacheContexts());
  }

  /**
   * Tests that saving the domain list saves only the domains that moved.
   */
  public function testListSaveKeepsUnmovedDomains(): void {
    $this->createUser([], 'root');
    $this->setCurrentUser($this->createUser(['administer domains']));
    /** @var \Drupal\domain\DomainListBuilder $list */
    $list = $this->container->get('entity_type.manager')->getListBuilder('domain');
    $form_state = new FormState();
    $form = $list->buildForm([], $form_state);
    // The browser posts the weights back as strings.
    $form_state->setValue('domains', [
      'one' => ['weight' => '1'],
      'two' => ['weight' => '3'],
    ]);
    $checksums = $this->container->get('cache_tags.invalidator.checksum');
    $one_tags = ['config:domain.record.one'];
    $two_tags = ['config:domain.record.two'];
    $one = $checksums->getCurrentChecksum($one_tags);
    $two = $checksums->getCurrentChecksum($two_tags);
    $list->submitForm($form, $form_state);
    $this->assertTrue($checksums->isValid($one, $one_tags), 'Domain one did not move and is not saved.');
    $this->assertFalse($checksums->isValid($two, $two_tags), 'Domain two moved and is saved.');
  }

}
