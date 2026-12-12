<?php

namespace Drupal\Tests\domain_source\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the cache contexts of the "Domain source" views filter.
 *
 * @group domain_source
 */
#[Group('domain_source')]
#[RunTestsInSeparateProcesses]
class DomainSourceViewsFilterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['domain', 'domain_source', 'field', 'node', 'system', 'user', 'views', 'options'];

  /**
   * Tests that filtering on the active domain varies by domain.
   */
  public function testActiveDomainVariesByDomain(): void {
    /** @var \Drupal\domain_source\Plugin\views\filter\DomainSource $filter */
    $filter = $this->container->get('plugin.manager.views.filter')->createInstance('domain_source', []);
    $filter->value = ['_active' => '_active'];
    $this->assertContains('domain', $filter->getCacheContexts());

    // A fixed domain does not depend on the request.
    $filter->value = ['one' => 'one'];
    $this->assertNotContains('domain', $filter->getCacheContexts());
  }

  /**
   * Tests that the post update stores the domain context in saved views.
   */
  public function testPostUpdateStoresDomainContext(): void {
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'domain', 'domain_source']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $this->container->get('domain_source.helper')->confirmFields('node', 'page');
    View::create([
      'id' => 'source_news',
      'base_table' => 'node_field_data',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_plugin' => 'default',
          'display_options' => [
            'filters' => [
              'field_domain_source_target_id' => [
                'id' => 'field_domain_source_target_id',
                'table' => 'node__field_domain_source',
                'field' => 'field_domain_source_target_id',
                'plugin_id' => 'domain_source',
                'operator' => 'in',
                'value' => ['_active' => '_active'],
              ],
            ],
          ],
        ],
      ],
    ])->save();
    // A view saved before the filter added the context.
    $config = $this->config('views.view.source_news');
    $contexts = $config->get('display.default.cache_metadata.contexts');
    $this->assertContains('domain', $contexts);
    $config->set('display.default.cache_metadata.contexts', array_values(array_diff($contexts, ['domain'])))->save();

    $this->container->get('module_handler')->loadInclude('domain_source', 'php', 'domain_source.post_update');
    $sandbox = [];
    domain_source_post_update_active_domain_filter_context($sandbox);
    $this->assertContains('domain', $this->config('views.view.source_news')->get('display.default.cache_metadata.contexts'));
  }

}
