<?php

namespace Drupal\domain;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityHandlerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\user\UserStorageInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Defines the access controller for the domain entity type.
 *
 * Note that this is not a node access check.
 */
class DomainAccessControlHandler extends EntityAccessControlHandler implements EntityHandlerInterface {

  /**
   * The entity type manager.
   *
   * Set by createInstance(), so that the constructor of subclasses stays
   * unchanged. A subclass with its own createInstance() gets it from the
   * container on first use, see hasOtherDomains().
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface|null
   */
  protected ?EntityTypeManagerInterface $entityTypeManager = NULL;

  public function __construct(
    EntityTypeInterface $entity_type,
    protected DomainElementManagerInterface $domainElementManager,
    protected UserStorageInterface $userStorage,
  ) {
    parent::__construct($entity_type);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type) {
    $instance = new static(
      $entity_type,
      $container->get('domain.element_manager'),
      $container->get('entity_type.manager')->getStorage('user')
    );
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function checkAccess(EntityInterface $entity, $operation, ?AccountInterface $account = NULL) {
    if (!($entity instanceof DomainInterface)) {
      return AccessResult::neutral();
    }
    $account = $this->prepareUser($account);
    // The site always keeps one active default domain: it is the fallback
    // for unknown hosts and the target of the inactive domain redirect. So
    // nobody may disable it, nor delete it while other domains need it. It
    // stops being the default only when another domain is made the default.
    if ($operation === 'disable' && $entity->isDefault()) {
      return AccessResult::forbidden()->addCacheableDependency($entity);
    }
    if ($operation === 'delete' && $entity->isDefault() && $this->hasOtherDomains($entity)) {
      return AccessResult::forbidden()
        ->addCacheableDependency($entity)
        ->addCacheTags($this->entityType->getListCacheTags());
    }
    // For the same reason, an inactive domain cannot become the default.
    if ($operation === 'default' && !$entity->status()) {
      return AccessResult::forbidden()->addCacheableDependency($entity);
    }
    // Check the global permission.
    if ($account->hasPermission('administer domains')) {
      return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($entity);
    }
    // Moving the default changes the fallback of every unknown host, so it
    // stays with the global permission.
    if ($operation === 'default') {
      return AccessResult::forbidden()->cachePerPermissions();
    }
    // Changing the status of a domain also needs the permission to see
    // inactive domains. On a new domain, it comes with creating it.
    if ($operation === 'enable' || $operation === 'disable') {
      if (!$account->hasPermission('access inactive domains')) {
        return AccessResult::forbidden()->cachePerPermissions();
      }
      if ($entity->isNew()) {
        return AccessResult::allowedIfHasPermission($account, 'create domains');
      }
      $operation = 'update';
    }
    // For view, we allow admins unless the domain is inactive.
    if ($operation === 'view' && ($entity->status() || $account->hasPermission('access inactive domains'))) {
      if ($account->hasPermission('view domain list') || $account->hasPermission('view domain entity')) {
        return AccessResult::allowed()->cachePerPermissions()->addCacheableDependency($entity);
      }
      return $this->checkDomainAdminAccess($entity, $account);
    }
    // For other operations, check that the user is a domain admin.
    if ($operation === 'update' && $account->hasPermission('edit assigned domains')) {
      return $this->checkDomainAdminAccess($entity, $account);
    }
    if ($operation === 'delete' && $account->hasPermission('delete assigned domains')) {
      return $this->checkDomainAdminAccess($entity, $account);
    }
    return AccessResult::forbidden()->cachePerPermissions()->addCacheableDependency($entity);
  }

  /**
   * Checks whether other domains than the given one exist.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The domain.
   *
   * @return bool
   *   TRUE when at least one other domain exists.
   */
  protected function hasOtherDomains(EntityInterface $entity): bool {
    // A subclass with its own createInstance() did not set the service.
    // @phpstan-ignore globalDrupalDependencyInjection.useDependencyInjection
    $this->entityTypeManager ??= \Drupal::entityTypeManager();
    return (bool) $this->entityTypeManager->getStorage('domain')->getQuery()
      ->accessCheck(FALSE)
      ->condition('id', $entity->id(), '<>')
      ->range(0, 1)
      ->count()
      ->execute();
  }

  /**
   * Allows access when the user is assigned to administer the domain.
   *
   * The answer depends on the user's own assignments, so it varies per user
   * and is invalidated when the user is saved.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The domain.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user account.
   *
   * @return \Drupal\Core\Access\AccessResult
   *   Allowed when the user administers the domain, forbidden otherwise.
   */
  protected function checkDomainAdminAccess(EntityInterface $entity, AccountInterface $account): AccessResult {
    $result = $this->isDomainAdmin($entity, $account) ? AccessResult::allowed() : AccessResult::forbidden();
    return $result->cachePerUser()
      ->addCacheableDependency($entity)
      ->addCacheableDependency($this->userStorage->load($account->id()));
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    if ($account->hasPermission('administer domains') || $account->hasPermission('create domains')) {
      return AccessResult::allowed();
    }
    return AccessResult::neutral();
  }

  /**
   * Checks if a user can administer a specific domain.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity to retrieve field data from.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user account.
   *
   * @return bool
   *   TRUE if a user can administer a specific domain, or FALSE.
   */
  public function isDomainAdmin(EntityInterface $entity, AccountInterface $account) {
    $user = $this->userStorage->load($account->id());
    $user_domains = $this->domainElementManager->getFieldValues($user, DomainInterface::DOMAIN_ADMIN_FIELD);
    return isset($user_domains[$entity->id()]);
  }

}
