<?php

namespace Drupal\Tests\advancedqueue_runner\Kernel;

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\Core\Routing\RouteMatch;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Routing\Route;

/**
 * Tests the settings against their schema, and the help text.
 *
 * @group advancedqueue_runner
 */
#[RunTestsInSeparateProcesses]
class ConfigSchemaTest extends KernelTestBase {

  use SchemaCheckTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['advancedqueue', 'advancedqueue_runner'];

  /**
   * The installed settings match the schema.
   */
  public function testInstalledSettings(): void {
    $this->installConfig(['advancedqueue_runner']);
    $config = $this->config('advancedqueue_runner.settings');
    $this->assertSame(5, $config->get('interval'));
    $this->assertSame(0, $config->get('auto-restart-in-cron'));
    $this->assertNull($config->get('runner-pid'));
    $this->assertTrue($this->checkConfigSchema(
      $this->container->get('config.typed'),
      'advancedqueue_runner.settings',
      $config->getRawData()
    ));
  }

  /**
   * Settings as a production site stores them match the schema.
   */
  public function testSiteSettings(): void {
    // The digital site's settings, including the "mode" key an older release
    // saved and a PID.
    $this->config('advancedqueue_runner.settings')->setData([
      'base_url' => 'https://islandora.traefik.me',
      'drush_path' => '/var/www/drupal/vendor/drush/drush/drush',
      'root_path' => '/var/www/drupal',
      'auto-restart-in-cron' => 1,
      'queues' => [
        'default' => 'default',
        'fits' => 'fits',
        'ocr_extract_text' => 'ocr_extract_text',
        'triplestore' => 'triplestore',
      ],
      'interval' => 5,
      'started_at' => 1740606028,
      'limit-jobs-running' => 2,
      'enforce-limit-jobs-all-queues' => 1,
      'advancedqueue_runner' => NULL,
      'runner-pid' => 105751,
      'mode' => 'limit',
    ])->save();
    $this->assertTrue($this->checkConfigSchema(
      $this->container->get('config.typed'),
      'advancedqueue_runner.settings',
      $this->config('advancedqueue_runner.settings')->getRawData()
    ));
  }

  /**
   * The module's help page text.
   */
  public function testHelp(): void {
    $route_match = new RouteMatch('help.page.advancedqueue_runner', new Route('/admin/help/advancedqueue_runner'));
    $help = (string) advancedqueue_runner_help('help.page.advancedqueue_runner', $route_match);
    $this->assertStringContainsString('<h3>About</h3>', $help);
    $this->assertStringContainsString('running in the background', $help);
    $this->assertSame('', advancedqueue_runner_help('system.admin', $route_match));
  }

}
