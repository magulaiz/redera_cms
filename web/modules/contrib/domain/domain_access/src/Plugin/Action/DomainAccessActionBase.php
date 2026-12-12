<?php

namespace Drupal\domain_access\Plugin\Action;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Action\ConfigurableActionBase;
use Drupal\Core\Config\Entity\ConfigEntityTypeInterface;
use Drupal\Core\Entity\DependencyTrait;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\domain\DomainStorageInterface;
use Drupal\domain_access\DomainAccessManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a base class for operations to change domain assignments.
 */
abstract class DomainAccessActionBase extends ConfigurableActionBase implements ContainerFactoryPluginInterface {

  use DependencyTrait;

  /**
   * The domain access manager.
   *
   * Set by create(), so that the constructor of subclasses stays unchanged.
   * A subclass with its own create() gets it from the container on first
   * use, see checkDomainsAccess().
   *
   * @var \Drupal\domain_access\DomainAccessManagerInterface|null
   */
  protected ?DomainAccessManagerInterface $domainAccessManager = NULL;

  /**
   * The current user, set like the manager.
   *
   * @var \Drupal\Core\Session\AccountInterface|null
   */
  protected ?AccountInterface $currentUser = NULL;

  /**
   * The answers of checkDomainsAccess(), keyed by account and domains.
   *
   * A bulk operation checks every selected entity with the same account and
   * domains, so the domains are loaded and checked once.
   *
   * @var \Drupal\Core\Access\AccessResultInterface[]
   */
  protected array $domainsAccess = [];

  /**
   * {@inheritdoc}
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected ConfigEntityTypeInterface $entityType,
    protected DomainStorageInterface $domainStorage,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager')->getDefinition('domain'),
      $container->get('entity_type.manager')->getStorage('domain'),
    );
    $instance->domainAccessManager = $container->get(DomainAccessManagerInterface::class);
    $instance->currentUser = $container->get('current_user');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'domain_id' => [],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $domains = $this->domainStorage->loadOptionsList();
    $form['domain_id'] = [
      '#type' => 'checkboxes',
      '#title' => t('Domains'),
      '#options' => $domains,
      '#default_value' => $this->configuration['domain_id'],
      '#required' => TRUE,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $this->configuration['domain_id'] = $form_state->getValue('domain_id');
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies() {
    if (isset($this->configuration['domain_id']) && !empty($this->configuration['domain_id'])) {
      $prefix = $this->entityType->getConfigPrefix() . '.';
      foreach ($this->configuration['domain_id'] as $id) {
        $this->addDependency('config', $prefix . $id);
      }
    }

    return $this->dependencies;
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    $access = $object->access('update', $account, TRUE);
    // The action changes the domain field, so it needs the same access as
    // the field on the entity form, as core's FieldUpdateActionBase does.
    if ($object instanceof FieldableEntityInterface && $object->hasField(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD)) {
      $access = $access->andIf($object->get(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD)->access('edit', $account, TRUE));
      $access = $access->andIf($this->checkDomainsAccess($object->getEntityTypeId(), $account));
    }
    return $return_as_object ? $access : $access->isAllowed();
  }

  /**
   * Checks that the account may assign every domain of this action.
   *
   * This is the rule of the domain field widget, which only offers these
   * domains: every domain with the "any" permission, otherwise the user's
   * own domains with the "assigned" permission.
   *
   * @param string $entity_type_id
   *   The type of the entity the action changes: users get editors, other
   *   entities get content.
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   The account, or NULL for the current user.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Allowed when every domain may be assigned.
   */
  protected function checkDomainsAccess(string $entity_type_id, ?AccountInterface $account): AccessResultInterface {
    // A subclass with its own create() did not set these services.
    // @phpstan-ignore globalDrupalDependencyInjection.useDependencyInjection
    $account ??= $this->currentUser ?? \Drupal::currentUser();
    // @phpstan-ignore globalDrupalDependencyInjection.useDependencyInjection
    $this->domainAccessManager ??= \Drupal::service(DomainAccessManagerInterface::class);
    [$any_permission, $assigned_permission] = $entity_type_id === 'user'
      ? ['assign editors to any domain', 'assign domain editors']
      : ['publish to any domain', 'publish to any assigned domain'];
    if ($account->hasPermission($any_permission)) {
      return AccessResult::allowed()->cachePerPermissions();
    }
    $domain_ids = array_filter($this->configuration['domain_id']);
    $key = $assigned_permission . ':' . $account->id() . ':' . implode(',', $domain_ids);
    return $this->domainsAccess[$key] ??= $this->checkAssignedDomainsAccess($domain_ids, $assigned_permission, $account);
  }

  /**
   * Checks that the account may assign each domain as one of its own.
   *
   * @param string[] $domain_ids
   *   The machine names of the domains.
   * @param string $assigned_permission
   *   The permission to assign the user's own domains.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Allowed when every domain may be assigned.
   */
  protected function checkAssignedDomainsAccess(array $domain_ids, string $assigned_permission, AccountInterface $account): AccessResultInterface {
    $result = AccessResult::allowed();
    foreach ($this->domainStorage->loadMultiple($domain_ids) as $domain) {
      if (!$this->domainAccessManager->hasDomainPermissions($account, $domain, [$assigned_permission])) {
        $result = AccessResult::forbidden();
        break;
      }
    }
    return $result->cachePerUser();
  }

}
