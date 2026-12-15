<?php

declare(strict_types=1);

namespace Drupal\Tests\solo_utilities\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\solo_utilities\Upgrade\PostMigrationSteps;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A 1.0.39 site that gets this module from Solo's post-update is fully moved.
 *
 * WHY THIS EXISTS. On a Solo 1.x site without this module, Solo's post-update
 * installs it, and core then marks every post-update of the new module as
 * already run. Only hook_modules_installed is left to move the stored
 * settings. It used to run the settings migration alone, so the inline CSS
 * class rename and the popup login z-index raise never ran on those sites.
 * Each assertion below goes red if hook_modules_installed skips its step.
 *
 * The site is built the way 1.0.39 left it: Solo installed (in core.extension
 * only, as Solo 2 cannot be installed without this module) and solo.settings
 * on its Solo 1 keys, written straight to config storage as a database from
 * 1.0.39 holds them: Solo 1 keys have no Solo 2 schema, and every save the
 * upgrade makes is still checked against the Solo 2 schema.
 *
 * @group solo_utilities
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('solo_utilities')]
#[RunTestsInSeparateProcesses]
class InstallPathPostMigrationStepsTest extends KernelTestBase {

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

    // Solo as 1.0.39 left it: installed, with Solo 1 setting names.
    $extensions = $this->config('core.extension');
    $extensions->set('theme', ['solo' => 0] + ($extensions->get('theme') ?? []))->save();
    $this->container->get('theme_handler')->reset();
    $this->writeSoloOneSettings(1000);
  }

  /**
   * Writes solo.settings on its Solo 1 keys, as a 1.0.39 database holds it.
   *
   * @param int $z_index
   *   The stored popup login z-index.
   */
  private function writeSoloOneSettings(int $z_index): void {
    $this->container->get('config.storage')->write('solo.settings', [
      'site_css_injector' => ".bottom-box { color: #333; }\n.not-a-solo-class { margin: 0; }",
      'popup_login_z_index' => $z_index,
    ]);
    $this->container->get('config.factory')->reset('solo.settings');
  }

  /**
   * Installing the module renames inline CSS classes and raises the z-index.
   */
  public function testInstallRunsTheStepsCoreMarksAsRun(): void {
    // Control: the fixture really is on Solo 1 names before the install.
    $this->assertSame(1000, $this->config('solo.settings')->get('popup_login_z_index'));
    $this->assertNull($this->config('solo.settings')->get('custom_code.inline_css'));

    $this->container->get('module_installer')->install(['solo_utilities']);

    $settings = $this->container->get('config.factory')->get('solo.settings');
    $css = $settings->get('custom_code.inline_css');
    $this->assertIsString($css, 'The settings migration moved the inline CSS to its Solo 2 key.');
    $this->assertStringContainsString('.solo-region-box--bottom', $css, 'The Solo 1 class in the inline CSS was renamed on the install path.');
    $this->assertStringNotContainsString('.bottom-box ', $css);
    $this->assertStringContainsString('.not-a-solo-class', $css, 'A class that is not Solo\'s is left alone.');
    $this->assertSame(10000, (int) $settings->get('popup_login.z_index'), 'A z-index below the sidebar menu layer was raised on the install path.');
  }

  /**
   * A z-index at or above the floor is never changed on the install path.
   */
  public function testInstallKeepsZindexAboveTheFloor(): void {
    $this->writeSoloOneSettings(6000);

    $this->container->get('module_installer')->install(['solo_utilities']);

    $this->assertSame(6000, (int) $this->container->get('config.factory')->get('solo.settings')->get('popup_login.z_index'));
  }

  /**
   * The install leaves the summary Solo's post-update returns to the owner.
   */
  public function testInstallLeavesSummaryWithTheCounts(): void {
    $this->container->get('module_installer')->install(['solo_utilities']);

    // The module installer rebuilds the container; read the live one.
    $steps = \Drupal::service(PostMigrationSteps::class);
    $summary = $steps->takeInstallSummary();
    $this->assertIsString($summary, 'The install path left a summary for the post-update to return.');
    $this->assertStringContainsString('Solo settings checked for', $summary);
    $this->assertStringContainsString('changed for 1: solo', $summary, 'The theme whose settings changed is named.');
    $this->assertStringContainsString('Solo inline CSS: 1 line(s) renamed.', $summary, 'The renamed class count is reported.');
    $this->assertStringContainsString('raised to 10000 where it was below 5002: solo 1000.', $summary, 'The raised z-index theme is reported.');
    $this->assertNull($steps->takeInstallSummary(), 'The summary is handed over once.');
  }

}
