<?php

namespace Drupal\domain_alias\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\domain_alias\DomainAliasInterface;

/**
 * Defines the domain alias entity.
 *
 * @ConfigEntityType(
 *    id = "domain_alias",
 *    label = @Translation("Domain alias"),
 *    module = "domain_alias",
 *    handlers = {
 *      "storage" = "Drupal\domain_alias\DomainAliasStorage",
 *      "access" = "Drupal\domain_alias\DomainAliasAccessControlHandler",
 *      "list_builder" = "Drupal\domain_alias\DomainAliasListBuilder",
 *      "form" = {
 *        "default" = "Drupal\domain_alias\Form\DomainAliasForm",
 *        "edit" = "Drupal\domain_alias\Form\DomainAliasForm",
 *        "delete" = "Drupal\domain_alias\Form\DomainAliasDeleteForm"
 *      }
 *    },
 *    config_prefix = "alias",
 *    admin_permission = "administer domain aliases",
 *    entity_keys = {
 *      "id" = "id",
 *      "domain_id" = "domain_id",
 *      "label" = "pattern",
 *      "uuid" = "uuid",
 *      "environment" = "environment",
 *      "weight" = "weight"
 *    },
 *    links = {
 *      "delete-form" = "/admin/config/domain/alias/delete/{domain_alias}",
 *      "edit-form" = "/admin/config/domain/alias/edit/{domain_alias}",
 *    },
 *    config_export = {
 *      "id",
 *      "domain_id",
 *      "pattern",
 *      "redirect",
 *      "environment",
 *      "weight",
 *    }
 *  )
 */
class DomainAlias extends ConfigEntityBase implements DomainAliasInterface {

  /**
   * The ID of the domain alias entity.
   *
   * @var string
   */
  protected $id;

  /**
   * The parent domain record ID.
   *
   * @var string
   */
  protected $domain_id;

  /**
   * The domain alias record UUID.
   *
   * @var string
   */
  protected $uuid;

  /**
   * The domain alias record pattern.
   *
   * @var string
   */
  protected $pattern;

  /**
   * The domain alias record redirect value.
   *
   * @var int
   */
  protected $redirect;

  /**
   * The domain alias record environment value.
   *
   * @var string
   */
  protected $environment;

  /**
   * The weight of the domain alias.
   *
   * @var int
   *
   * @see \Drupal\domain_alias\DomainAliasStorage::loadByEnvironmentMatch()
   */
  protected $weight = 0;

  /**
   * {@inheritdoc}
   */
  public static function preCreate(EntityStorageInterface $storage, array &$values) {
    parent::preCreate($storage, $values);
    $count = $storage->getQuery()->accessCheck(FALSE)->count()->execute();
    $values += [
      'weight' => $count + 1,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getPattern() {
    return $this->pattern;
  }

  /**
   * {@inheritdoc}
   */
  public function getEnvironment() {
    return $this->environment ?? 'default';
  }

  /**
   * {@inheritdoc}
   */
  public function getDomainId() {
    return $this->domain_id;
  }

  /**
   * {@inheritdoc}
   */
  public function getDomain() {
    // The alias keeps the machine name of its domain, not the numeric
    // domain_id property of the domain record.
    return \Drupal::entityTypeManager()->getStorage('domain')->load($this->domain_id);
  }

  /**
   * {@inheritdoc}
   */
  public function getRedirect() {
    return $this->redirect;
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(EntityStorageInterface $storage, $update = TRUE) {
    parent::postSave($storage, $update);
    // Invalidate cache tags relevant to domains. The page cache answers
    // before a domain is negotiated, and also keeps responses without the
    // rendered tag, like the redirect to an alias target.
    \Drupal::service('cache_tags.invalidator')->invalidateTags([
      'rendered',
      'url.site',
      'http_response',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public static function postDelete(EntityStorageInterface $storage, array $entities) {
    parent::postDelete($storage, $entities);
    // Cached pages may still be served for the deleted alias.
    \Drupal::service('cache_tags.invalidator')->invalidateTags([
      'rendered',
      'url.site',
      'http_response',
    ]);
  }

}
