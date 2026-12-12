<?php

namespace Drupal\domain\Plugin\Action;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Action\ActionBase;
use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\domain\DomainInterface;

/**
 * Sets the domain is_default property to 1.
 */
#[Action(
  id: 'domain_default_action',
  label: new TranslatableMarkup('Set default domain record'),
  type: 'domain',
)]
class DefaultDomain extends ActionBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?DomainInterface $domain = NULL) {
    $domain->saveDefault();
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    // The domain's own access rule refuses what would break the site,
    // like deleting or disabling the default domain.
    $access_result = AccessResult::allowedIfHasPermission($account, 'administer domains')
      ->andIf($object->access('default', $account, TRUE));
    return $return_as_object ? $access_result : $access_result->isAllowed();
  }

}
