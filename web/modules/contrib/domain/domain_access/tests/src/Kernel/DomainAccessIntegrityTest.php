<?php

namespace Drupal\Tests\domain_access\Kernel;

use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Session\AccountInterface;
use Drupal\domain\DomainInterface;
use Drupal\domain_access\DomainAccessManagerInterface;
use Drupal\domain_access\Form\DomainAccessSettingsForm;
use Drupal\domain_access\Hook\DomainAccessNodeHooks;
use Drupal\domain_access\Plugin\views\access\DomainAccessContent;
use Drupal\domain_access\Plugin\views\access\DomainAccessEditor;
use Drupal\domain_access\DomainAccessManager;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\NodeInterface;
use Drupal\Tests\domain\Traits\DomainTestTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Routing\Route;

/**
 * Tests access cacheability, rebuild flags and permissions of domain_access.
 *
 * @group domain_access
 */
#[Group('domain_access')]
#[RunTestsInSeparateProcesses]
class DomainAccessIntegrityTest extends KernelTestBase {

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
    'options',
    'domain',
    'domain_access',
  ];

  /**
   * The two test domains.
   *
   * @var \Drupal\domain\DomainInterface[]
   */
  protected array $domains;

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
      ->create(['type' => 'article', 'name' => 'Article'])->save();
    $this->container->get('module_handler')->loadInclude('domain_access', 'install');
    domain_access_install();
    // The first user is the super user, who bypasses every check.
    $this->createUser();
    $this->setBaseHostname();
    $this->domainCreateTestDomains(2);
    $this->domains = array_values($this->container->get('entity_type.manager')->getStorage('domain')->loadMultipleSorted());
  }

  /**
   * Creates an article on one domain.
   */
  protected function createArticleOn(string $domain_id) {
    return $this->createNode([
      'type' => 'article',
      DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD => [$domain_id],
      DomainAccessManagerInterface::DOMAIN_ACCESS_ALL_FIELD => 0,
    ]);
  }

  /**
   * Tests that "publish to any domain" lets editors edit on every domain.
   *
   * This is the long-standing behavior of the node access grants, and the
   * documentation describes it.
   */
  public function testPublishToAnyDomainEditsEverywhere(): void {
    [$one] = $this->domains;
    $this->container->get('domain.negotiation_context')->setDomain($one);
    $node = $this->createArticleOn($one->id());
    $user = $this->createUser([
      'access content',
      'edit domain content',
      'delete domain content',
      'publish to any domain',
    ]);
    $this->assertSame([], $user->get(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD)->getValue());
    $this->assertTrue($node->access('update', $user));
    $this->assertTrue($node->access('delete', $user));
  }

  /**
   * Tests that node access answers read from the user's domains vary by user.
   */
  public function testNodeAccessCacheability(): void {
    [$one, $two] = $this->domains;
    $this->container->get('domain.negotiation_context')->setDomain($one);
    $node = $this->createArticleOn($one->id());
    $assigned = $this->createUser(['edit domain content']);
    $assigned->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$one->id()])->save();
    $elsewhere = $this->createUser(['edit domain content']);
    $elsewhere->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$two->id()])->save();
    $hooks = $this->container->get(DomainAccessNodeHooks::class);
    $allowed = $hooks->nodeAccess($node, 'update', $assigned);
    $neutral = $hooks->nodeAccess($node, 'update', $elsewhere);
    $this->assertTrue($allowed->isAllowed());
    $this->assertFalse($neutral->isAllowed());
    // Same permissions, other domains, another answer: the answers vary per
    // user, and a change of the user's domains clears them.
    foreach ([[$allowed, $assigned], [$neutral, $elsewhere]] as [$result, $user]) {
      $this->assertContains('user', $result->getCacheContexts());
      $this->assertContains('user:' . $user->id(), $result->getCacheTags());
    }
    // An answer from permissions alone varies by permissions only.
    $other = $hooks->nodeAccess($node, 'update', $this->createUser(['access content']));
    $this->assertSame(['user.permissions'], $other->getCacheContexts());
  }

  /**
   * Tests that create access varies by user.
   */
  public function testCreateAccessCacheability(): void {
    [$one, $two] = $this->domains;
    $this->container->get('domain.negotiation_context')->setDomain($one);
    $here = $this->createUser(['create domain content']);
    $here->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$one->id()])->save();
    $elsewhere = $this->createUser(['create domain content']);
    $elsewhere->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$two->id()])->save();
    $hooks = $this->container->get(DomainAccessNodeHooks::class);
    $allowed = $hooks->nodeCreateAccess($here, [], 'article');
    $neutral = $hooks->nodeCreateAccess($elsewhere, [], 'article');
    // Same roles, other domains: another answer, so another cache variation.
    $this->assertTrue($allowed->isAllowed());
    $this->assertFalse($neutral->isAllowed());
    foreach ([[$allowed, $here], [$neutral, $elsewhere]] as [$result, $user]) {
      $this->assertContains('user', $result->getCacheContexts());
      $this->assertContains('user:' . $user->id(), $result->getCacheTags());
    }
  }

  /**
   * Tests that the views route access check varies by user.
   */
  public function testViewsRouteAccessCacheability(): void {
    [$one] = $this->domains;
    $user = $this->createUser(['publish to any assigned domain']);
    $user->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$one->id()])->save();
    $route = new Route('/test/{arg_0}', [
      'domain_permission' => 'publish to any assigned domain',
      'domain_all_permission' => 'publish to any domain',
    ], ['_domain_access_views' => 'TRUE']);
    $check = $this->container->get('access_check.domain_access_views');
    $result = $check->access($route, $user, $one->id());
    $this->assertTrue($result->isAllowed());
    $this->assertContains('user', $result->getCacheContexts());
    $this->assertContains('user:' . $user->id(), $result->getCacheTags());

    // The views access plugins vary per user too.
    foreach ([DomainAccessContent::class, DomainAccessEditor::class] as $class) {
      $plugin = $class::create($this->container, [], 'test', []);
      $this->assertSame(['user'], $plugin->getCacheContexts());
    }
    $this->assertContains('user.permissions', $check->access($route, $this->createUser(['publish to any domain']), $one->id())->getCacheContexts());
  }

  /**
   * Tests that changing a grant setting asks for a permissions rebuild.
   */
  public function testGrantSettingFlagsRebuild(): void {
    // Both the function of older cores and the service of Drupal 11.4 keep
    // the flag in this state entry.
    $state = $this->container->get('state');
    $form_object = DomainAccessSettingsForm::create($this->container);

    // Saving without a change of grant settings does not.
    $state->delete('node.node_access_needs_rebuild');
    $form_state = (new FormState())->setValues(['node_advanced_tab' => 1]);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);
    $this->assertFalse((bool) $state->get('node.node_access_needs_rebuild'));

    $form_state = (new FormState())->setValues(['per_bundle_grants' => 1]);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);
    $this->assertTrue((bool) $this->config('domain_access.settings')->get('per_bundle_grants'));
    $this->assertTrue((bool) $state->get('node.node_access_needs_rebuild'));
  }

  /**
   * Tests that per-type permissions leave roles with their content type.
   */
  public function testTypePermissionsFollowTheType(): void {
    $this->container->get('entity_type.manager')->getStorage('node_type')
      ->create(['type' => 'event', 'name' => 'Event'])->save();
    $this->createRole(['update event content on assigned domains', 'access content'], 'editor');
    $this->container->get('entity_type.manager')->getStorage('node_type')->load('event')->delete();
    $role_storage = $this->container->get('entity_type.manager')->getStorage('user_role');
    $role_storage->resetCache();
    $role = $role_storage->load('editor');
    $this->assertFalse($role->hasPermission('update event content on assigned domains'));
    $this->assertTrue($role->hasPermission('access content'));
  }

  /**
   * Tests that the domain bulk actions need access to the domain field.
   */
  public function testActionsNeedFieldAccess(): void {
    [$one, $two] = $this->domains;
    $this->container->get('domain.negotiation_context')->setDomain($one);
    $node = $this->createArticleOn($one->id());
    $actions = $this->container->get('plugin.manager.action');
    $add = $actions->createInstance('domain_access_add_action', ['domain_id' => [$two->id()]]);
    $remove = $actions->createInstance('domain_access_remove_action', ['domain_id' => [$one->id()]]);

    // An editor of domain one who may not change the domains of content.
    $editor = $this->createUser(['access content', 'edit domain content']);
    $editor->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$one->id()])->save();
    $this->assertTrue($node->access('update', $editor));
    $this->assertFalse($add->access($node, $editor));
    $this->assertFalse($remove->access($node, $editor));

    // With the field, as on the content form, the actions are available.
    $publisher = $this->createUser(['access content', 'edit domain content', 'publish to any assigned domain']);
    $publisher->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$one->id()])->save();
    $this->assertTrue($node->get(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD)->access('edit', $publisher));
    $add_one = $actions->createInstance('domain_access_add_action', ['domain_id' => [$one->id()]]);
    $this->assertTrue($add_one->access($node, $publisher));
    // But only to the domains the widget offers: their own.
    $this->assertFalse($add->access($node, $publisher));
    $any_publisher = $this->createUser(['access content', 'edit domain content', 'publish to any domain']);
    $this->assertTrue($add->access($node, $any_publisher));

    // The same rule for editors of domains.
    $assigner = $this->createUser(['access content', 'administer users', 'assign domain editors']);
    $assigner->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$one->id()])->save();
    $member = $this->createUser(['access content']);
    $add_editor_one = $actions->createInstance('domain_access_add_editor_action', ['domain_id' => [$one->id()]]);
    $add_editor_two = $actions->createInstance('domain_access_add_editor_action', ['domain_id' => [$two->id()]]);
    $this->assertTrue($add_editor_one->access($member, $assigner));
    $this->assertFalse($add_editor_two->access($member, $assigner));

    // Domains left unchecked in the action form are stored as 0, and never
    // written to the field.
    $form_configuration = ['domain_id' => [$two->id() => $two->id(), $one->id() => 0]];
    $add_from_form = $actions->createInstance('domain_access_add_action', $form_configuration);
    $add_from_form->execute($node);
    $this->assertSame([$one->id(), $two->id()], array_column($node->get(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD)->getValue(), 'target_id'));

    // Nobody makes themselves an editor of a domain without the permission.
    $user = $this->createUser(['access content']);
    $add_editor = $actions->createInstance('domain_access_add_editor_action', ['domain_id' => [$two->id()]]);
    $this->assertTrue($user->access('update', $user));
    $this->assertFalse($add_editor->access($user, $user));
  }

  /**
   * Tests that a bulk operation checks the domains of the action once.
   */
  public function testActionChecksDomainsOnce(): void {
    [$one, $two] = $this->domains;
    // Counts the checks, and leaves the answers to the real manager.
    $manager = new class($this->container->get('domain_access.manager')) implements DomainAccessManagerInterface {

      /**
       * The number of checks of a user's domain permissions.
       */
      public int $checks = 0;

      public function __construct(protected DomainAccessManagerInterface $inner) {}

      /**
       * {@inheritdoc}
       */
      public function checkEntityAccess(FieldableEntityInterface $entity, AccountInterface $account) {
        return $this->inner->checkEntityAccess($entity, $account);
      }

      /**
       * {@inheritdoc}
       */
      public function hasDomainPermissions(AccountInterface $account, DomainInterface $domain, array $permissions, $conjunction = 'AND') {
        $this->checks++;
        return $this->inner->hasDomainPermissions($account, $domain, $permissions, $conjunction);
      }

      /**
       * {@inheritdoc}
       */
      public function getContentUrls(FieldableEntityInterface $entity) {
        return $this->inner->getContentUrls($entity);
      }

      /**
       * {@inheritdoc}
       */
      public static function getAccessValues(FieldableEntityInterface $entity, $field_name = DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD) {
        return DomainAccessManager::getAccessValues($entity, $field_name);
      }

      /**
       * {@inheritdoc}
       */
      public static function getAllValue(FieldableEntityInterface $entity) {
        return DomainAccessManager::getAllValue($entity);
      }

    };
    $this->container->set('domain_access.manager', $manager);
    $this->container->get('domain.negotiation_context')->setDomain($one);
    $publisher = $this->createUser(['access content', 'edit domain content', 'publish to any assigned domain']);
    $publisher->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, [$one->id(), $two->id()])->save();
    $action = $this->container->get('plugin.manager.action')
      ->createInstance('domain_access_add_action', ['domain_id' => [$one->id(), $two->id()]]);

    $nodes = array_map(fn(): NodeInterface => $this->createArticleOn($one->id()), range(1, 5));
    foreach ($nodes as $node) {
      $this->assertTrue($action->access($node, $publisher));
    }
    // Two domains, checked for the first node only.
    $this->assertSame(2, $manager->checks);

    // Other domains are checked again.
    $action->setConfiguration(['domain_id' => [$two->id()]]);
    $this->assertTrue($action->access($this->createArticleOn($one->id()), $publisher));
    $this->assertSame(3, $manager->checks);
  }

}
