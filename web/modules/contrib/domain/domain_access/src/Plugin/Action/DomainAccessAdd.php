<?php

namespace Drupal\domain_access\Plugin\Action;

use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\domain_access\DomainAccessManager;
use Drupal\domain_access\DomainAccessManagerInterface;

/**
 * Assigns a node to a domain.
 */
#[Action(
  id: 'domain_access_add_action',
  label: new TranslatableMarkup('Add domain to content'),
  type: 'node',
)]
class DomainAccessAdd extends DomainAccessActionBase {

  /**
   * {@inheritdoc}
   */
  public function execute($object = NULL) {
    $save = FALSE;
    $values = [];
    if ($object) {
      // The configuration form stores unchecked domains as 0.
      $ids = array_filter($this->configuration['domain_id']);
      $existing_values = DomainAccessManager::getAccessValues($object);
      $values = $existing_values;
      foreach ($ids as $domain_id) {
        if (!isset($existing_values[$domain_id])) {
          $save = TRUE;
          $values[$domain_id] = $domain_id;
        }
      }
    }
    if ($save) {
      $object->set(DomainAccessManagerInterface::DOMAIN_ACCESS_FIELD, array_keys($values));
      $object->save();
    }
  }

}
