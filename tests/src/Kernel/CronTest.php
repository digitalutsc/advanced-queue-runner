<?php

namespace Drupal\Tests\advancedqueue_runner\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\advancedqueue_runner\Traits\RunnerProcessTrait;
use Drupal\advancedqueue_runner\Classes\Runner;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests when cron restarts the runner.
 *
 * Restarting starts the real runner script, which boots the site and runs
 * until it is killed, so only the cases that start nothing are tested.
 *
 * @group advancedqueue_runner
 */
#[RunTestsInSeparateProcesses]
class CronTest extends KernelTestBase {

  use RunnerProcessTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['advancedqueue', 'advancedqueue_runner'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['advancedqueue_runner']);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->killProcesses();
    parent::tearDown();
  }

  /**
   * Sets the runner settings and runs the module's cron hook.
   *
   * @param int $auto_restart
   *   The auto-restart-in-cron setting.
   * @param int|null $pid
   *   The stored runner PID.
   *
   * @return int|null
   *   The runner PID stored after cron.
   */
  protected function runCron(int $auto_restart, ?int $pid) {
    $this->config('advancedqueue_runner.settings')
      ->set('auto-restart-in-cron', $auto_restart)
      ->set('runner-pid', $pid)
      ->save();
    advancedqueue_runner_cron();
    return $this->config('advancedqueue_runner.settings')->get('runner-pid');
  }

  /**
   * A runner that is still running is left alone.
   */
  public function testRunningRunner(): void {
    $pid = $this->startSleepProcess();
    $this->assertSame($pid, $this->runCron(1, $pid));
    $this->assertTrue(Runner::statusByPid($pid));
  }

  /**
   * Nothing is started without auto-restart, even if the runner died.
   */
  public function testAutoRestartOff(): void {
    $pid = $this->deadProcessId();
    $this->assertSame($pid, $this->runCron(0, $pid));
  }

  /**
   * Nothing is started when the runner was never started or was stopped.
   */
  public function testNoRunner(): void {
    $this->assertNull($this->runCron(1, NULL));
  }

}
