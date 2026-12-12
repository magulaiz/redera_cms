<?php

namespace Drupal\domain\Plugin\Action;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Action\ActionBase;
use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\domain\DomainInterface;

/**
 * Deletes a domain record.
 */
#[Action(
  id: 'domain_delete_action',
  label: new TranslatableMarkup('Delete domain record'),
  type: 'domain',
)]
class DeleteDomain extends ActionBase {

  /**
   * {@inheritdoc}
   */
  public function execute(?DomainInterface $domain = NULL) {
    $domain->delete();
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    // The domain's own access rule refuses what would break the site,
    // like deleting or disabling the default domain.
    $access_result = AccessResult::allowedIfHasPermission($account, 'administer domains')
      ->andIf($object->access('delete', $account, TRUE));
    return $return_as_object ? $access_result : $access_result->isAllowed();
  }

}
