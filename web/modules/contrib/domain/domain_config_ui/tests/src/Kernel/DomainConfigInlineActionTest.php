<?php

namespace Drupal\Tests\domain_config_ui\Kernel;

use Drupal\Core\Render\RenderContext;
use Drupal\Core\Url;
use Drupal\domain\Entity\Domain;
use Drupal\domain_config_ui\Controller\DomainConfigUIController;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\InvalidParameterException;

/**
 * Tests the inline enable action of Domain Config UI.
 *
 * @group domain_config_ui
 */
#[Group('domain_config_ui')]
#[RunTestsInSeparateProcesses]
class DomainConfigInlineActionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    // The domain_config language_manager decorator needs the language module
    // on this branch, see DomainConfigRegistrationTest.
    'language',
    'domain',
    'domain_config',
    'domain_config_ui',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('domain');
    $this->installConfig(['system', 'domain_config_ui']);

    foreach (['example_com' => 'Example', 'one_example_com' => 'One'] as $id => $name) {
      Domain::create([
        'id' => $id,
        'hostname' => str_replace('_', '.', $id),
        'name' => $name,
        'scheme' => 'http',
        'status' => 1,
        'weight' => 0,
        'is_default' => $id === 'example_com',
      ])->save();
    }
  }

  /**
   * Returns the domains system.site is registered for.
   *
   * @return string[]
   *   The domain IDs.
   */
  protected function getRegisteredDomains(): array {
    $overridable = $this->container->get('config.factory')
      ->get('domain_config_ui.settings')
      ->get('overridable_configurations') ?? [];
    foreach ($overridable as $configuration) {
      if ($configuration['name'] === 'system.site') {
        return $configuration['domains'];
      }
    }
    return [];
  }

  /**
   * Tests enabling without a destination, and inspecting a configuration.
   */
  public function testEnableWithoutDestinationAndInspect(): void {
    // The action works on the domain of the request.
    $this->container->get('domain.negotiation_context')->setDomain(Domain::load('one_example_com'));
    // No destination: the action returns to the list instead of failing.
    $request = Request::create('/admin/config/domain/config_ui/enable/one_example_com/system.site');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
    $controller = DomainConfigUIController::create($this->container);
    $response = $controller->ajaxOperation('enable', 'one_example_com', 'system.site');
    $this->assertStringEndsWith('/admin/config/domain/config-ui/list', parse_url($response->getTargetUrl(), PHP_URL_PATH));
    $this->assertContains('one_example_com', $this->getRegisteredDomains());

    // Enable is the only operation of the route. Taking a form out of the
    // interface goes through the delete form, which also deletes its
    // overrides: one that kept applying would make the form look broken.
    try {
      Url::fromRoute('domain_config_ui.inline_action', [
        'op' => 'disable',
        'domain_id' => 'one_example_com',
        'config_names' => 'system.site',
      ])->toString();
      $this->fail('The inline action has no disable operation.');
    }
    catch (InvalidParameterException) {
    }

    // Inspecting an unknown domain or configuration is a page not found.
    foreach ([['missing', 'system.site'], ['one_example_com', 'system.site']] as [$domain_id, $config_name]) {
      try {
        $controller->inspectConfig($domain_id, $config_name);
        $this->fail("$domain_id / $config_name is not found.");
      }
      catch (NotFoundHttpException) {
      }
    }
    $this->container->get('config.storage')->createCollection('domain.one_example_com')->write('system.site', ['name' => 'One']);
    $page = $this->container->get('renderer')->executeInRenderContext(new RenderContext(), fn() => $controller->inspectConfig('one_example_com', 'system.site'));
    $this->assertArrayHasKey('text', $page);
  }

}
