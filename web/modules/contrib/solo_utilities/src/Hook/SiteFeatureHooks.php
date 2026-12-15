<?php

declare(strict_types=1);

namespace Drupal\solo_utilities\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Template\Attribute;
use Drupal\block\BlockInterface;
use Drupal\node\NodeInterface;
use Drupal\solo_utilities\Feature\BlockBranding;
use Drupal\solo_utilities\Feature\FormDecorator;
use Drupal\solo_utilities\Service\BlockTitleSettings;
use Drupal\solo_utilities\Service\NodeWidthForm;
use Drupal\solo_utilities\Settings\SettingsReader;
use Drupal\solo_utilities\Theme\SoloThemeDetectionInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Hook implementations for solo_utilities.
 *
 * @internal
 */
final class SiteFeatureHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly SoloThemeDetectionInterface $detection,
    private readonly SettingsReader $themeSettings,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RequestStack $requestStack,
    private readonly BlockTitleSettings $blockTitleSettings,
    private readonly BlockBranding $blockBranding,
    private readonly FormDecorator $formDecorator,
  ) {}

  /**
   * Implements hook_help().
   *
   * Theme scope: none. Reads no theme; the help page is theme independent.
   *
   * @return string|null
   *   The help text, or NULL for other routes.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string|NULL {
    if ($route_name !== 'help.page.solo_utilities') {
      return NULL;
    }
    $output = '<h2>' . $this->t('About') . '</h2>';
    $output .= '<p>' . $this->t('The Solo Utilities module adds features, utilities and settings to the Solo theme for advanced site building, and the tools that move a site from Solo 1 to Solo 2. For more information, see the <a href=":project">online documentation for the Solo Utilities module</a>.', [
      ':project' => 'https://www.drupal.org/project/solo_utilities',
    ]) . '</p>';
    $output .= '<h2>' . $this->t('Uses') . '</h2>';
    $output .= '<dl>';
    $output .= '<dt>' . $this->t('Setting a custom width on a content item') . '</dt>';
    $output .= '<dd>' . $this->t('Turn on custom widths in the Solo theme settings. The content form then offers a width for each content item; choose <em>None</em> to keep the default width.') . '</dd>';
    $output .= '<dt>' . $this->t('Managing color scheme rules') . '</dt>';
    $output .= '<dd>' . $this->t('Under <em>Configuration</em> > <em>System</em> > <em>Solo Utilities</em> > <em>Color Schemes</em>, a rule applies a Solo color scheme to the pages that match its conditions.') . '</dd>';
    $output .= '<dt>' . $this->t('Creating a sub-theme') . '</dt>';
    $output .= '<dd>' . $this->t('Run <code>drush solo:subtheme my_theme</code> to create a Solo sub-theme in one step.') . '</dd>';
    $output .= '<dt>' . $this->t('Upgrading from Solo 1 to Solo 2') . '</dt>';
    $output .= '<dd>' . $this->t('Run <code>drush solo:preflight</code> to list what in your sub-themes and custom modules needs a change. The <em>Solo upgrade</em> page under <em>Configuration</em> > <em>System</em> shows each Solo theme, its occupied regions and its upgrade state. <code>drush solo:settings-restore</code> restores settings and <code>drush solo:migrate-classes</code> renames Solo 1 classes and ids.') . '</dd>';
    $output .= '<dt>' . $this->t('Keeping old custom code working') . '</dt>';
    $output .= '<dd>' . $this->t('The Solo Utilities Compatibility sub-module lets custom code that reads Solo settings by their old names, or calls the Solo 1 helper functions, keep working. Install it only when <code>drush solo:preflight</code> reports such a call.') . '</dd>';
    $output .= '</dl>';
    return $output;
  }

  /**
   * Implements hook_form_FORM_ID_alter().
   *
   * Theme scope: default. Node forms render under the admin theme; the width
   * field must still show. isActive() would remove the feature. Solo's own node
   * form template runs only with Solo active, after the width field is added.
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $form_id
   *   The form id.
   */
  #[Hook('form_node_form_alter')]
  public function formNodeFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $this->addNodeWidthField($form, $form_state);
    if ($this->detection->isActive()) {
      $this->formDecorator->alterNodeForm($form);
    }
  }

  /**
   * The widths the node form offers, keyed by the class each one prints.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The width options.
   */
  private function widthOptions(): array {
    return [
      'none' => $this->t('None'),
      'sw-800' => $this->t('800px / 50rem'),
      'sw-1024' => $this->t('1024px / 64rem'),
      'sw-1280' => $this->t('1280px / 80rem'),
      'sw-1440' => $this->t('1440px / 90rem'),
      'sw-1600' => $this->t('1600px / 100rem'),
      'sw-1920' => $this->t('1920px / 120rem'),
      'sw-2560' => $this->t('2560px / 160rem'),
      'sw-100' => $this->t('100%'),
    ];
  }

  /**
   * The posted node width, or NULL when it is missing or not an offered one.
   *
   * The node hooks read the raw request, which skips the form's select
   * validation, so the value is checked against the offered widths here.
   *
   * @return string|null
   *   An offered width key, or NULL.
   */
  private function postedWidth(): ?string {
    $request = $this->requestStack->getCurrentRequest();
    $value = $request?->request->get('custom_node_width');
    if (!is_string($value) || !array_key_exists($value, $this->widthOptions())) {
      return NULL;
    }
    return $value;
  }

  /**
   * Adds the custom width field, under the default Solo theme's setting.
   *
   * @param array<mixed> $form
   *   The node form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  private function addNodeWidthField(array &$form, FormStateInterface $form_state): void {
    if ($this->detection->isDefault()) {
      $default_theme = $this->detection->defaultThemeName();
      if ($this->themeSettings->forTheme($default_theme)->bool('layout.width.per_node_enabled')) {
        /** @var \Drupal\Core\Entity\EntityFormInterface $form_object */
        $form_object = $form_state->getFormObject();
        $node = $form_object->getEntity();
        if ($node instanceof NodeInterface) {
          $current_width_class = 'none';
          $node_id = $node->id();
          if ($node_id) {
            /** @var \Drupal\Core\Entity\ContentEntityInterface[] $current_width */
            $current_width = $this->entityTypeManager->getStorage('node_width')->loadByProperties([
              'node_id' => $node_id,
            ]);
            $current_width_class = !empty($current_width) ? reset($current_width)->get('width_class')->value : 'none';
          }
          $width_options = $this->widthOptions();
          $form['custom_node_width'] = [
            '#type' => 'select',
            '#title' => $this->t('Custom width'),
            '#options' => $width_options,
            '#default_value' => $current_width_class,
            '#attributes' => [
              'name' => 'custom_node_width',
            ],
            '#weight' => 999,
          ];
          // Add a custom submit handler to ensure the width gets correctly.
          // Core resolves 'Class::method' through the class resolver (11.3+).
          $form['#submit'][] = NodeWidthForm::class . '::submit';
        }
      }
    }
  }

  /**
   * Implements hook_node_presave().
   *
   * Saves the custom width value when the node is saved.
   *
   * Theme scope: default. Saves run under the admin theme; same reason as the
   * node form.
   */
  #[Hook('node_presave')]
  public function nodePresave(NodeInterface $node): void {
    // Check if the Solo theme or its sub-themes are active.
    if ($this->detection->isDefault()) {
      // The posted value, only when it is one of the offered widths.
      $custom_width = $this->postedWidth();
      if ($custom_width === NULL) {
        // Exit if no width is provided.
        return;
      }
      $node_width_storage = $this->entityTypeManager->getStorage('node_width');
      $node_id = $node->id();
      if ($node_id) {
        if ($custom_width && $custom_width !== 'none') {
          /** @var \Drupal\Core\Entity\ContentEntityInterface[] $existing */
          $existing = $node_width_storage->loadByProperties([
            'node_id' => $node_id,
          ]);
          if (!empty($existing)) {
            $node_width = reset($existing);
            $node_width->set('width_class', $custom_width);
          }
          else {
            $node_width = $node_width_storage->create([
              'node_id' => $node_id,
              'width_class' => $custom_width,
            ]);
          }
          $node_width->save();
        }
        elseif ($custom_width === 'none') {
          // Remove custom width if 'None' is selected.
          $existing = $node_width_storage->loadByProperties([
            'node_id' => $node_id,
          ]);
          if (!empty($existing)) {
            $node_width = reset($existing);
            $node_width->delete();
          }
        }
      }
    }
  }

  /**
   * Implements hook_node_insert().
   *
   * Saves the custom width value when a new node is created.
   *
   * Theme scope: default. Saves run under the admin theme; same reason as the
   * node form.
   */
  #[Hook('node_insert')]
  public function nodeInsert(NodeInterface $node): void {
    // Check if the Solo theme or its sub-themes are active.
    if ($this->detection->isDefault()) {
      // The posted value, only when it is one of the offered widths.
      $custom_width = $this->postedWidth();
      // Check if custom width is not NULL and not 'none'.
      if ($custom_width !== NULL && $custom_width !== 'none') {
        // Get the storage for the node_width entity.
        $node_width_storage = $this->entityTypeManager->getStorage('node_width');
        // Create and save a new node_width entity for the node.
        $node_width = $node_width_storage->create([
          'node_id' => $node->id(),
          'width_class' => $custom_width,
        ]);
        // Save the node_width entity.
        $node_width->save();
      }
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter().
   *
   * Theme scope: default. Block forms render under the admin theme; the
   * setting is read from the default theme.
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  #[Hook('form_block_form_alter')]
  public function formBlockFormAlter(array &$form, FormStateInterface $form_state): void {
    if (!$this->blockTitleSettings->isEnabled()) {
      return;
    }
    /** @var \Drupal\Core\Entity\EntityFormInterface $form_object */
    $form_object = $form_state->getFormObject();
    $block = $form_object->getEntity();
    if (!$block instanceof BlockInterface) {
      return;
    }
    // If the block does NOT support 'label_display', do not alter the form.
    if (!isset($form['settings']['label_display'])) {
      return;
    }
    // Capture original label_display value and stored custom setting.
    $original = $form['settings']['label_display']['#default_value'] ?? NULL;
    $stored = $this->blockTitleSettings->get($block, 'solo_block_title_visibility');
    // Determine the default for dropdown.
    $default = $stored ?? match (TRUE) {
      $original === 'visible' || $original === TRUE => 'visible',
            $original === '0' || $original === FALSE => 'visually_hidden',
            $original === NULL => 'none',
            default => 'visible',
    };
    // Unset the core checkbox.
    unset($form['settings']['label_display']);
    $dropdown_visibility = [
      '#type' => 'select',
      '#title' => $this->t('Block title visibility mode'),
      '#options' => [
        'visible' => $this->t('Visible (always render)'),
        'visually_hidden' => $this->t('Visually hidden (screen readers only)'),
        'none' => $this->t('Do not render at all'),
      ],
      '#default_value' => $default,
      '#description' => $this->t('Controls how this block title is rendered in the HTML.'),
      '#parents' => [
        'settings',
        'solo_block_title_visibility',
      ],
    ];
    $heading_level = $this->blockTitleSettings->get($block, 'solo_block_title_tag') ?? 'h2';
    $dropdown_tag = [
      '#type' => 'select',
      '#title' => $this->t('Block title tag'),
      '#options' => [
        'h1' => $this->t('H1 (⚠ Avoid unless this is the main page heading)'),
        'h2' => $this->t('H2'),
        'h3' => $this->t('H3'),
        'h4' => $this->t('H4'),
        'h5' => $this->t('H5'),
        'h6' => $this->t('H6'),
        'div' => $this->t('Div (non-semantic wrapper)'),
      ],
      '#default_value' => $heading_level,
      '#description' => $this->t('Choose an HTML wrapper for the block title. Use H2–H6 for headings. Use "Div" if you do not want to affect heading structure. Avoid H1 unless this is the primary page title.'),
      '#parents' => [
        'settings',
        'solo_block_title_tag',
      ],
      '#states' => [
        'visible' => [
          ':input[name="settings[solo_block_title_visibility]"]' => [
            '!value' => 'none',
          ],
        ],
      ],
    ];
    // Insert both fields after 'label'.
    $new_settings = [];
    foreach ($form['settings'] as $key => $field) {
      $new_settings[$key] = $field;
      if ($key === 'label') {
        $new_settings['solo_block_title_visibility'] = $dropdown_visibility;
        $new_settings['solo_block_title_tag'] = $dropdown_tag;
      }
    }
    $form['settings'] = $new_settings;
    // Attach entity builder.
    $form['#entity_builders'][] = BlockTitleSettings::class . '::buildEntity';
  }

  /**
   * Implements hook_preprocess_block().
   *
   * Theme scope: default. Kept as before: the flag is read from the default
   * theme. Candidate for active; owner decision.
   *
   * @param array<mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    // The module's one preprocess_block, so the active-theme feature runs here.
    if ($this->detection->isActive()) {
      $this->blockBranding->preprocess($variables, $this->themeSettings->forTheme($this->detection->activeThemeName()));
    }
    $variables['solo_block_title_visibility_enabled'] = $this->blockTitleSettings->isEnabled();
    if (!$variables['solo_block_title_visibility_enabled']) {
      return;
    }
    $id = $variables['elements']['#id'] ?? NULL;
    if (!$id) {
      return;
    }
    /** @var \Drupal\block\BlockInterface|null $block */
    $block = $this->entityTypeManager->getStorage('block')->load($id);
    if (!$block instanceof BlockInterface) {
      return;
    }
    $settings = $block->get('settings') ?? [];
    // Resolve final visibility mode.
    $custom_mode = $this->blockTitleSettings->get($block, 'solo_block_title_visibility');
    $legacy = $settings['label_display'] ?? NULL;
    $mode = $custom_mode ?? match (TRUE) {
      $legacy === 'visually_hidden', $legacy === '0', $legacy === FALSE, $legacy === NULL => 'visually_hidden',
            $legacy === '1', $legacy === TRUE => 'visible',
            default => 'visible',
    };
    // Store for use in Twig.
    $variables['configuration']['solo_block_title_visibility'] = $mode;
    // Ensure title_attributes is always safe.
    if (!isset($variables['title_attributes']) || !$variables['title_attributes'] instanceof Attribute) {
      $variables['title_attributes'] = new Attribute($variables['title_attributes'] ?? []);
    }
    // Ensure label is available if missing.
    if (empty($variables['label']) && empty($variables['configuration']['label'])) {
      $label = $variables['elements']['#configuration']['label'] ?? NULL;
      if (!$label && !empty($settings['label'])) {
        $label = $settings['label'];
      }
      // Clean fallback for plugin ID.
      if (!$label && !empty($variables['plugin_id'])) {
        if (str_starts_with($variables['plugin_id'], 'views_block:')) {
          // Extract view and display ID: views_block:view_id-display_id.
          $plugin_parts = explode(':', $variables['plugin_id']);
          $view_parts = explode('-', $plugin_parts[1] ?? '');
          if (count($view_parts) >= 2) {
            [$view_id, $display_id] = $view_parts;
            $label = ucwords(str_replace('_', ' ', $view_id)) . ' - ' . ucwords(str_replace('_', ' ', $display_id));
          }
        }
        else {
          // Fallback for other plugin types.
          $label = ucwords(str_replace([
            '_',
            ':',
          ], [
            ' ',
            ' ',
          ], $variables['plugin_id']));
        }
      }
      $variables['label'] = $label;
      $variables['configuration']['label'] = $label;
    }
    // Apply final visibility behavior.
    switch ($mode) {
      case 'none':
        unset($variables['label']);
        break;

      case 'visually_hidden':
        $variables['title_attributes']->addClass('visually-hidden');
        break;

      case 'visible':
      default:
        // No change.
        break;
    }
    $allowed_tags = [
      'div',
      'h1',
      'h2',
      'h3',
      'h4',
      'h5',
      'h6',
    ];
    $tag = $this->blockTitleSettings->get($block, 'solo_block_title_tag') ?? 'h2';
    $tag = in_array($tag, $allowed_tags, TRUE) ? $tag : 'h2';
    $variables['configuration']['solo_block_title_tag'] = $tag;
  }

}
