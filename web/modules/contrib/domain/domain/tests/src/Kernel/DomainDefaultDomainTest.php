<?php

namespace Drupal\Tests\domain\Kernel;

use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Config\ConfigValueException;
use Drupal\Core\Form\FormState;
use Drupal\domain\Controller\DomainController;
use Drupal\domain\DomainInterface;
use Drupal\domain\DomainStorageInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the site always keeps one active default domain.
 *
 * The default domain is the fallback for unknown hosts and the target of the
 * redirect away from inactive domains. Losing it, or making it inactive,
 * breaks every visit to an inactive domain.
 *
 * @group domain
 */
#[Group('domain')]
#[RunTestsInSeparateProcesses]
class DomainDefaultDomainTest extends KernelTestBase {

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
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'user', 'domain']);
    $this->domainStorage()->create([
      'id' => 'one',
      'hostname' => 'one.example.com',
      'name' => 'One',
      'scheme' => 'http',
      'is_default' => TRUE,
    ])->save();
    $this->domainStorage()->create(['id' => 'two', 'hostname' => 'two.example.com', 'name' => 'Two', 'scheme' => 'http'])->save();
    $this->domainStorage()->create([
      'id' => 'three',
      'hostname' => 'three.example.com',
      'name' => 'Three',
      'scheme' => 'http',
      'status' => FALSE,
    ])->save();
    // The first user is the super user, who bypasses every check.
    $this->createUser([], 'root');
  }

  /**
   * Returns the domain storage.
   */
  protected function domainStorage(): DomainStorageInterface {
    return $this->container->get('entity_type.manager')->getStorage('domain');
  }

  /**
   * Loads a domain from storage, never from the static cache.
   */
  protected function loadDomain(string $id): DomainInterface {
    $this->domainStorage()->resetCache();
    return $this->domainStorage()->load($id);
  }

  /**
   * Tests that the default only moves by making another domain the default.
   */
  public function testDefaultOnlyMovesToAnotherDomain(): void {
    // Clearing "Default domain" on the default keeps it the default.
    $this->loadDomain('one')->set('is_default', FALSE)->save();
    $this->assertSame('one', $this->domainStorage()->loadDefaultId());

    // Making another domain the default replaces the previous one.
    $this->loadDomain('two')->saveDefault();
    $this->domainStorage()->resetCache();
    $this->assertSame(['two'], array_keys($this->domainStorage()->loadByProperties(['is_default' => TRUE])));

    // A save that would make a domain the default but is refused, here for
    // a hostname that is already registered, leaves the default in place.
    $refused = $this->domainStorage()->create([
      'id' => 'four',
      'hostname' => 'one.example.com',
      'name' => 'Four',
      'scheme' => 'http',
      'is_default' => TRUE,
    ]);
    try {
      $refused->save();
      $this->fail('The duplicate hostname is refused.');
    }
    catch (ConfigValueException) {
    }
    $this->domainStorage()->resetCache();
    $this->assertSame(['two'], array_keys($this->domainStorage()->loadByProperties(['is_default' => TRUE])));
  }

  /**
   * Tests that the default domain stays active.
   */
  public function testDefaultStaysActive(): void {
    // disable() leaves the default alone.
    $this->loadDomain('one')->disable();
    $this->assertTrue($this->loadDomain('one')->status());

    // The edit form refuses to make the default inactive.
    $this->setCurrentUser($this->createUser(['administer domains']));
    $form_object = $this->container->get('entity_type.manager')->getFormObject('domain', 'edit');
    $form_object->setEntity($this->loadDomain('one'));
    $form_state = (new FormState())->setValues([
      'hostname' => 'one.example.com',
      'name' => 'One',
      'scheme' => 'http',
      'status' => '0',
      'weight' => '1',
      'path_prefix' => '',
      'validate_url' => 0,
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);
    $this->assertArrayHasKey('status', $form_state->getErrors());
    $this->assertTrue($this->loadDomain('one')->status());
  }

  /**
   * Tests the domain operations that move the default or change a status.
   */
  public function testOperationAccess(): void {
    $admin = $this->createUser(['administer domains']);
    $one = $this->loadDomain('one');
    $two = $this->loadDomain('two');
    $three = $this->loadDomain('three');

    // Even a domain administrator may not delete or disable the default, nor
    // make an inactive domain the default.
    $this->assertFalse($one->access('delete', $admin));
    $this->assertFalse($one->access('disable', $admin));
    $this->assertFalse($three->access('default', $admin));
    $this->assertTrue($two->access('delete', $admin));
    $this->assertTrue($two->access('disable', $admin));
    $this->assertTrue($two->access('default', $admin));
    $this->assertTrue($three->access('enable', $admin));

    // Without other domains, the default domain can be deleted, as when a site
    // is cleaned up domain by domain.
    $access_handler = $this->container->get('entity_type.manager')->getAccessControlHandler('domain');
    $this->loadDomain('two')->delete();
    $this->loadDomain('three')->delete();
    $access_handler->resetCache();
    $this->assertTrue($this->loadDomain('one')->access('delete', $admin));
    $this->domainStorage()->create([
      'id' => 'two',
      'hostname' => 'two.example.com',
      'name' => 'Two',
      'scheme' => 'http',
    ])->save();
    $this->domainStorage()->create([
      'id' => 'three',
      'hostname' => 'three.example.com',
      'name' => 'Three',
      'scheme' => 'http',
      'status' => FALSE,
    ])->save();
    $access_handler->resetCache();
    $two = $this->loadDomain('two');
    $three = $this->loadDomain('three');

    // An editor assigned to domain two edits it, but never moves the default.
    // Changing its status also needs "access inactive domains".
    $editor = $this->createUser(['edit assigned domains', 'view domain list']);
    $editor->set(DomainInterface::DOMAIN_ADMIN_FIELD, ['two'])->save();
    $this->assertTrue($two->access('update', $editor));
    $this->assertFalse($two->access('default', $editor));
    $this->assertFalse($two->access('disable', $editor));
    $status_editor = $this->createUser(['edit assigned domains', 'access inactive domains']);
    $status_editor->set(DomainInterface::DOMAIN_ADMIN_FIELD, ['two'])->save();
    $this->assertTrue($two->access('disable', $status_editor));
    $this->assertFalse($two->access('default', $status_editor));
    // Not assigned to domain three.
    $this->assertFalse($this->loadDomain('three')->access('enable', $status_editor));

    // The inline route of the domain list asks the same rule.
    $controller = new DomainController();
    $this->assertFalse($controller->checkOperationAccess($two, 'default', $editor)->isAllowed());
    $this->assertFalse($controller->checkOperationAccess($two, 'disable', $editor)->isAllowed());
    $this->assertTrue($controller->checkOperationAccess($two, 'disable', $status_editor)->isAllowed());
    $this->assertFalse($controller->checkOperationAccess($one, 'disable', $admin)->isAllowed());

    // So do the actions.
    $actions = $this->container->get('plugin.manager.action');
    $this->assertFalse($actions->createInstance('domain_delete_action')->access($one, $admin));
    $this->assertFalse($actions->createInstance('domain_disable_action')->access($one, $admin));
    $this->assertFalse($actions->createInstance('domain_default_action')->access($three, $admin));
    $this->assertTrue($actions->createInstance('domain_delete_action')->access($two, $admin));
    $this->assertFalse($actions->createInstance('domain_delete_action')->access($two, $editor));
  }

  /**
   * Tests that the edit form shows the default and status only when allowed.
   */
  public function testFormFieldAccess(): void {
    $editor = $this->createUser(['edit assigned domains', 'view domain list']);
    $editor->set(DomainInterface::DOMAIN_ADMIN_FIELD, ['two'])->save();
    $this->setCurrentUser($editor);
    $form = $this->container->get('entity.form_builder')->getForm($this->loadDomain('two'), 'edit');
    $this->assertFalse($form['is_default']['#access']);

    $this->setCurrentUser($this->createUser(['administer domains']));
    $form = $this->container->get('entity.form_builder')->getForm($this->loadDomain('two'), 'edit');
    $this->assertTrue($form['is_default']['#access']);
    $this->assertFalse($form['is_default']['#disabled']);
    // On the default itself, the checkbox cannot be unchecked.
    $form = $this->container->get('entity.form_builder')->getForm($this->loadDomain('one'), 'edit');
    $this->assertTrue($form['is_default']['#disabled']);
  }

  /**
   * Tests that access read from the user's assignments varies by user.
   */
  public function testAssignedAccessVariesByUser(): void {
    $assigned = $this->createUser(['edit assigned domains']);
    $assigned->set(DomainInterface::DOMAIN_ADMIN_FIELD, ['two'])->save();
    $other = $this->createUser(['edit assigned domains']);
    $two = $this->loadDomain('two');
    $allowed = $two->access('update', $assigned, TRUE);
    $refused = $two->access('update', $other, TRUE);
    $this->assertTrue($allowed->isAllowed());
    $this->assertFalse($refused->isAllowed());
    // Two users with the same permissions get different answers, so the
    // answers vary per user, and a change of the user's assignments clears
    // them.
    foreach ([[$allowed, $assigned], [$refused, $other]] as [$result, $user]) {
      $this->assertInstanceOf(CacheableDependencyInterface::class, $result);
      $this->assertContains('user', $result->getCacheContexts());
      $this->assertContains('user:' . $user->id(), $result->getCacheTags());
    }
  }

}
