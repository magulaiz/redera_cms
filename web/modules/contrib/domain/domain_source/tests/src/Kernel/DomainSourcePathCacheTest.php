<?php

namespace Drupal\Tests\domain_source\Kernel;

use Drupal\domain_source\DomainSourceElementManagerInterface;
use Drupal\domain_source\HttpKernel\DomainSourcePathProcessor;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\domain\Traits\DomainTestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Routing\Route;

/**
 * Tests the size of the cache of processed paths.
 *
 * @group domain_source
 */
#[Group('domain_source')]
#[RunTestsInSeparateProcesses]
class DomainSourcePathCacheTest extends KernelTestBase {

  use DomainTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'domain',
    'domain_source',
    'field',
    'node',
    'system',
    'user',
  ];

  /**
   * Tests that the cache keeps a bounded number of paths.
   *
   * A long process links many entities once each. The cache keeps the most
   * recent paths only, and still serves a repeated one.
   */
  public function testCacheIsBounded(): void {
    $this->installEntitySchema('domain');
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installConfig(['domain', 'domain_source', 'system']);
    $this->installSchema('node', ['node_access']);
    $this->domainCreateTestDomains(2);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $this->container->get('domain_source.helper')->confirmFields('node', 'page');
    $domains = array_values($this->container->get('entity_type.manager')->getStorage('domain')->loadMultipleSorted());
    [$active, $source] = $domains;
    $node = Node::create([
      'type' => 'page',
      'title' => 'Sourced',
      DomainSourceElementManagerInterface::DOMAIN_SOURCE_FIELD => $source->id(),
    ]);
    $node->save();

    $processor = $this->container->get('domain_source.path_processor');
    $processor->clearCache();
    $cache = new \ReflectionProperty(DomainSourcePathProcessor::class, 'cache');
    // The cache keeps at most 1000 paths, see
    // DomainSourcePathProcessor::CACHE_LIMIT.
    $limit = 1000;
    // The route options of a link to the node, as the URL generator gives
    // them.
    $route = new Route('/node/{node}');
    $route->setOption('parameters', ['node' => ['type' => 'entity:node']]);
    $link = [
      'entity' => $node,
      'active_domain' => $active,
      'route_name' => 'entity.node.canonical',
      'route' => $route,
      'route_parameters' => ['node' => (string) $node->id()],
    ];

    // More distinct paths than the cache keeps: each is still rewritten to
    // the source domain of the node.
    $options = [];
    foreach (range(1, $limit + 100) as $page) {
      $options = $link + ['query' => ['page' => $page]];
      $processor->processOutbound('/node/' . $node->id(), $options);
      $this->assertSame($source->id(), $options['domain']->id(), "Page $page");
    }
    $this->assertLessThanOrEqual($limit, count($cache->getValue()));

    // A repeated path is served from the cache: it adds no entry.
    $count = count($cache->getValue());
    $options = $link + ['query' => ['page' => $limit + 100]];
    $processor->processOutbound('/node/' . $node->id(), $options);
    $this->assertSame($source->id(), $options['domain']->id());
    $this->assertCount($count, $cache->getValue());
  }

}
