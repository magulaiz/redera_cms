<?php

declare(strict_types=1);

namespace Drupal\Tests\solo\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Solo's post-update that every 1.x site runs to reach 2.0.
 *
 * WHY THIS EXISTS. solo_post_update_install_solo_utilities() is the only step
 * that brings a Solo 1.x site (theme only, no Solo Utilities) to Solo 2: it
 * installs the module, and the module's hook_modules_installed then moves the
 * stored settings. Nothing else tested that hand-over. Each assertion below
 * goes red if the post-update stops installing the module or stops returning
 * the owner's summary.
 *
 * The site is built the way 1.0.x left it: Solo installed in core.extension
 * only, and solo.settings written straight to config storage on a Solo 1 key
 * (site_global_width, which solo_utilities' config map moves to
 * layout.width.global).
 *
 * @group solo
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('solo')]
#[RunTestsInSeparateProcesses]
class SoloPostUpdateInstallUtilitiesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);

    // Solo as 1.0.x left it: installed, with a Solo 1 setting name.
    $extensions = $this->config('core.extension');
    $extensions->set('theme', ['solo' => 0] + ($extensions->get('theme') ?? []))->save();
    $this->container->get('theme_handler')->reset();
    $this->container->get('config.storage')->write('solo.settings', [
      'site_global_width' => 'sw-1280',
    ]);
    $this->container->get('config.factory')->reset('solo.settings');

    // The post-update lives in a procedural file the autoloader never loads.
    require_once dirname(__DIR__, 3) . '/solo.post_update.php';
  }

  /**
   * A site without the module gets it installed and its settings moved.
   */
  public function testModuleAbsentIsInstalledAndSettingsMigrated(): void {
    // Controls: the module is absent and the key is still the Solo 1 name.
    $this->assertFalse($this->container->get('module_handler')->moduleExists('solo_utilities'));
    $this->assertSame('sw-1280', $this->config('solo.settings')->get('site_global_width'));
    $this->assertNull($this->config('solo.settings')->get('layout.width.global'));

    $message = solo_post_update_install_solo_utilities();

    // The installer rebuilds the container; read the live one.
    $this->assertTrue(\Drupal::moduleHandler()->moduleExists('solo_utilities'), 'The post-update enabled Solo Utilities.');
    $this->assertStringContainsString('Solo settings checked for', $message, 'The module summary is returned, not the fallback line.');
    $this->assertStringNotContainsString('already enabled', $message);
    $settings = \Drupal::configFactory()->get('solo.settings');
    $this->assertSame('sw-1280', $settings->get('layout.width.global'), 'The Solo 1 key reached its Solo 2 name.');
    $this->assertNull($settings->get('site_global_width'), 'The Solo 1 key is gone.');
  }

  /**
   * A site that already has the module is left alone and told so.
   */
  public function testModulePresentIsNotInstalledTwice(): void {
    $this->container->get('module_installer')->install(['solo_utilities']);
    $before = \Drupal::configFactory()->get('core.extension')->get('module');
    $this->assertArrayHasKey('solo_utilities', $before);

    $message = solo_post_update_install_solo_utilities();

    $this->assertStringContainsString('already enabled', $message);
    $this->assertSame($before, \Drupal::configFactory()->get('core.extension')->get('module'), 'The module list is unchanged.');
    $this->assertTrue(\Drupal::moduleHandler()->moduleExists('solo_utilities'));
  }

}
