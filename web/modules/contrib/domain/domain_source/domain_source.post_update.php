<?php

/**
 * @file
 * Post update functions for the Domain Source module.
 */

use Drupal\Core\Config\Entity\ConfigEntityUpdater;
use Drupal\views\ViewEntityInterface;

/**
 * Vary the views filtered on "Domain source = Active domain" by domain.
 */
function domain_source_post_update_active_domain_filter_context(?array &$sandbox = NULL): void {
  if (!\Drupal::moduleHandler()->moduleExists('views')) {
    return;
  }
  // A view stores the cache contexts of its displays when it is saved. The
  // filter now adds the domain context, so the views using it are saved
  // again to store it. Before Drupal 11, ConfigEntityUpdater saves trusted
  // data, which a view saves without computing its cache contexts: the
  // callback saves the view itself, and returns FALSE.
  \Drupal::classResolver(ConfigEntityUpdater::class)
    ->update($sandbox, 'view', function (ViewEntityInterface $view): bool {
      foreach ($view->get('display') as $display) {
        foreach ($display['display_options']['filters'] ?? [] as $filter) {
          if (($filter['plugin_id'] ?? NULL) === 'domain_source' && in_array('_active', (array) ($filter['value'] ?? []), TRUE)) {
            $view->save();
            return FALSE;
          }
        }
      }
      return FALSE;
    });
}
