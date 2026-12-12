<?php

namespace Drupal\domain_access\Form;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\RedundantEditableConfigNamesTrait;
use Drupal\Core\Url;
use Drupal\node\NodeAccessRebuild;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Settings for the module.
 *
 * @package Drupal\domain_access\Form
 */
class DomainAccessSettingsForm extends ConfigFormBase {

  use RedundantEditableConfigNamesTrait;

  /**
   * The settings that change the node access records.
   */
  protected const GRANT_SETTINGS = ['access_fields_removal', 'per_bundle_grants'];

  /**
   * The node access rebuild service, from Drupal 11.4.
   *
   * @var \Drupal\node\NodeAccessRebuild|null
   */
  protected ?NodeAccessRebuild $nodeAccessRebuild = NULL;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    if ($container->has(NodeAccessRebuild::class)) {
      $instance->nodeAccessRebuild = $container->get(NodeAccessRebuild::class);
    }
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'domain_access_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['node_advanced_tab'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Move Domain Access fields to advanced node settings'),
      '#config_target' => 'domain_access.settings:node_advanced_tab',
      '#description' => $this->t('When checked the Domain Access fields will be shown as a tab in the advanced settings on node edit form. However, if you have placed the fields in a field group already, they will not be moved.'),
    ];
    $form['node_advanced_tab_open'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Open the Domain Access details'),
      '#description' => $this->t('Set the details tab to be open by default.'),
      '#config_target' => 'domain_access.settings:node_advanced_tab_open',
      '#states' => [
        'visible' => [
          ':input[name="node_advanced_tab"]' => ['checked' => TRUE],
        ],
      ],
    ];
    $form['access_fields_removal'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Allow removal of Domain Access fields (Experimental)'),
      '#config_target' => 'domain_access.settings:access_fields_removal',
      '#description' => $this->t(
        // phpcs:ignore Drupal.Semantics.FunctionT.Concat
        'When enabled, Domain Access fields can be safely removed from entity types.<br>' .
        'Be sure to <a href=":node_access_rebuild">rebuild permissions</a> after enabling or disabling this feature.<br>' .
        'See issue <a href="https://www.drupal.org/i/3408521">#3408521</a> for details.', [
          ':node_access_rebuild' => Url::fromRoute('node.configure_rebuild_confirm')->toString(),
        ]
      ),
    ];
    $form['per_bundle_grants'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable per-bundle node access grants (Experimental)'),
      '#config_target' => 'domain_access.settings:per_bundle_grants',
      '#description' => $this->t(
        // phpcs:ignore Drupal.Semantics.FunctionT.Concat
        'Generates node access grants based on the node’s content type. This provides more granular access control while preserving the default global grants.<br>' .
        'Be sure to <a href=":node_access_rebuild">rebuild permissions</a> after enabling or disabling this feature.<br>' .
        'See issue <a href="https://www.drupal.org/i/3554767">#3554767</a> for details.', [
          ':node_access_rebuild' => Url::fromRoute('node.configure_rebuild_confirm')->toString(),
        ]
      ),
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * A change of a setting that changes the node access records flags the
   * rebuild, so core shows its "Content permissions have been changed"
   * message until the permissions are rebuilt.
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $config = $this->config('domain_access.settings');
    $before = [];
    foreach (static::GRANT_SETTINGS as $key) {
      $before[$key] = (bool) $config->get($key);
    }
    parent::submitForm($form, $form_state);
    $config = $this->config('domain_access.settings');
    foreach (static::GRANT_SETTINGS as $key) {
      if ((bool) $config->get($key) !== $before[$key]) {
        // Drupal 11.4 replaced node_access_needs_rebuild() by a service.
        DeprecationHelper::backwardsCompatibleCall(
          \Drupal::VERSION,
          '11.4.0',
          fn() => $this->nodeAccessRebuild?->setNeedsRebuild(),
          fn() => node_access_needs_rebuild(TRUE),
        );
        break;
      }
    }
  }

}
