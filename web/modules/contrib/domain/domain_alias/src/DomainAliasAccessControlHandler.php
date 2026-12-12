<?php

namespace Drupal\domain_alias;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\domain\DomainAccessControlHandler;

/**
 * Defines the access controller for the domain alias entity type.
 */
class DomainAliasAccessControlHandler extends DomainAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  public function checkAccess(EntityInterface $entity, $operation, ?AccountInterface $account = NULL) {
    // We only care about DomainAlias entities.
    if (!($entity instanceof DomainAliasInterface)) {
      return AccessResult::neutral();
    }
    $account = $this->prepareUser($account);
    // Check the global permission.
    if ($account->hasPermission('administer domain aliases')) {
      return AccessResult::allowed()->cachePerPermissions();
    }
    // For other actions we allow users who administer the parent domain and
    // have the permission of the operation.
    $permissions = [
      'view' => 'view domain aliases',
      'create' => 'create domain aliases',
      'update' => 'edit domain aliases',
      'delete' => 'delete domain aliases',
    ];
    $domain = $entity->getDomain();
    if (!isset($permissions[$operation]) || !$account->hasPermission($permissions[$operation]) || $domain === NULL) {
      return AccessResult::forbidden()->cachePerPermissions()->addCacheableDependency($entity);
    }
    return $this->checkDomainAdminAccess($domain, $account)->addCacheableDependency($entity);
  }

}
