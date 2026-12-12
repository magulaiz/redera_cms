<?php

namespace Drupal\Tests\domain\Kernel;

use Drupal\Core\Session\AnonymousUserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests what anonymous visitors of an inactive domain reach.
 *
 * They are sent to the default domain, except on the paths listed in "Paths
 * that should be accessible for inactive domains", like the login page.
 *
 * @group domain
 */
#[Group('domain')]
#[RunTestsInSeparateProcesses]
class DomainInactiveDomainTest extends KernelTestBase {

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
    User::create(['uid' => 0, 'name' => ''])->save();
  }

  /**
   * Creates the default domain and an inactive domain on the given hosts.
   */
  protected function createDomains(string $inactive_hostname = 'two.example.com', string $inactive_prefix = ''): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('domain');
    $storage->create([
      'id' => 'one',
      'hostname' => 'one.example.com',
      'name' => 'One',
      'scheme' => 'http',
      'is_default' => TRUE,
    ])->save();
    $storage->create([
      'id' => 'two',
      'hostname' => $inactive_hostname,
      'path_prefix' => $inactive_prefix,
      'name' => 'Two',
      'scheme' => 'http',
      'status' => FALSE,
    ])->save();
  }

  /**
   * Runs the domain request subscriber for an anonymous visit of a URL.
   *
   * @return \Symfony\Component\HttpFoundation\Response|null
   *   The response the subscriber set, if any.
   */
  protected function visit(string $url): ?Response {
    $request = Request::create($url);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $stack = $this->container->get('request_stack');
    while ($stack->getCurrentRequest()) {
      $stack->pop();
    }
    $stack->push($request);
    $this->container->get('domain.negotiator')->getActiveDomain(TRUE);
    $event = new RequestEvent($this->container->get('http_kernel'), $request, HttpKernelInterface::MAIN_REQUEST);
    $this->container->get('domain.subscriber')->onKernelRequestDomain($event);
    return $event->getResponse();
  }

  /**
   * Tests the redirect and its page cache entry.
   */
  public function testRedirectToDefaultDomain(): void {
    $this->createDomains();
    $response = $this->visit('http://two.example.com/node/1');
    $this->assertSame(302, $response?->getStatusCode());
    $this->assertStringStartsWith('http://one.example.com/', $response->headers->get('Location'));

    // The page cache keeps the redirect under the http_response tag, which
    // core adds to every cached response. Enabling the domain must clear it,
    // or anonymous visitors keep being sent away after launch.
    $checksums = $this->container->get('cache_tags.invalidator.checksum');
    $checksum = $checksums->getCurrentChecksum(['http_response']);
    $this->container->get('entity_type.manager')->getStorage('domain')->load('two')->enable();
    $this->assertFalse($checksums->isValid($checksum, ['http_response']));
    $this->assertNull($this->visit('http://two.example.com/node/1'));
  }

  /**
   * Tests that the listed paths are open on the route level at once.
   */
  public function testListedPathsReachTheRouteCheck(): void {
    $this->createDomains();
    $anonymous = new AnonymousUserSession();
    $access_manager = $this->container->get('access_manager');
    $reset_parameters = ['uid' => 1, 'timestamp' => 12345, 'hash' => 'abc'];

    $this->assertNotNull($this->visit('http://two.example.com/user/register'));
    $this->assertFalse($access_manager->checkNamedRoute('user.register', [], $anonymous));
    $this->assertFalse($access_manager->checkNamedRoute('user.reset', $reset_parameters, $anonymous));

    // A path added to the setting is open without a router rebuild, both to
    // the request subscriber and to the route access check. A concrete path
    // opens that page only.
    $this->config('domain.settings')
      ->set('login_paths', "/user/login\r\n/user/password\r\n/user/register\r\n/user/reset/1/12345/abc")
      ->save();
    $this->assertNull($this->visit('http://two.example.com/user/register'));
    $this->assertTrue($access_manager->checkNamedRoute('user.register', [], $anonymous));
    $this->assertNull($this->visit('http://two.example.com/user/reset/1/12345/abc'));
    $this->assertTrue($access_manager->checkNamedRoute('user.reset', $reset_parameters, $anonymous));
    $this->assertFalse($access_manager->checkNamedRoute('user.reset', ['hash' => 'other'] + $reset_parameters, $anonymous));

    // A route pattern written in the setting keeps opening the whole route.
    $this->config('domain.settings')
      ->set('login_paths', "/user/login\r\n/user/reset/{uid}/{timestamp}/{hash}")
      ->save();
    $this->assertTrue($access_manager->checkNamedRoute('user.reset', ['hash' => 'other'] + $reset_parameters, $anonymous));

    // An active domain is open everywhere.
    $this->container->get('entity_type.manager')->getStorage('domain')->load('two')->enable();
    $this->visit('http://two.example.com/node/1');
    $this->assertTrue($access_manager->checkNamedRoute('user.reset', ['hash' => 'other'] + $reset_parameters, $anonymous));
  }

  /**
   * Tests the login page of an inactive domain under a path prefix.
   */
  public function testPrefixedLoginPath(): void {
    $this->config('domain.settings')->set('path_prefix', TRUE)->save();
    $this->container->get('kernel')->rebuildContainer();
    $this->createDomains('one.example.com', 'fr');
    $this->assertNull($this->visit('http://one.example.com/fr/user/login'));
    $this->assertNotNull($this->visit('http://one.example.com/fr/node/1'));
  }

  /**
   * Tests that a default domain saved inactive never redirects to itself.
   *
   * Domain records refuse that state, but configuration written before
   * that rule, or by hand, may still hold it.
   */
  public function testInactiveDefaultDoesNotLoop(): void {
    $this->createDomains();
    $this->config('domain.record.one')->set('status', FALSE)->save();
    $this->container->get('entity_type.manager')->getStorage('domain')->resetCache();
    $this->assertNull($this->visit('http://one.example.com/node/1'));
  }

}
