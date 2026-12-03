<?php

namespace Drupal\Tests\advancedqueue_runner\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\advancedqueue_runner\Traits\RunnerProcessTrait;
use Drupal\advancedqueue_runner\Classes\Runner;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Runner process wrapper with a harmless sleep process.
 *
 * @group advancedqueue_runner
 */
#[RunTestsInSeparateProcesses]
class RunnerTest extends KernelTestBase {

  use RunnerProcessTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['advancedqueue', 'advancedqueue_runner'];

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->killProcesses();
    parent::tearDown();
  }

  /**
   * A started command runs in the background until it is stopped.
   */
  public function testStartAndStop(): void {
    $runner = new Runner('sleep 120');
    $pid = $runner->getPid();
    $this->processIds[] = $pid;

    $this->assertIsInt($pid);
    $this->assertGreaterThan(0, $pid);
    $this->assertNotSame(getmypid(), $pid);
    $this->assertTrue($runner->status());
    $this->assertTrue(Runner::statusByPid($pid));

    $this->assertTrue($runner->stop());
    $this->assertFalse($runner->status());
    $this->assertFalse(Runner::statusByPid($pid));
  }

  /**
   * A runner made from a stored PID reports and stops that process.
   */
  public function testStoredPid(): void {
    $pid = $this->startSleepProcess();
    $runner = new Runner();
    $runner->setPid($pid);
    $this->assertSame($pid, $runner->getPid());
    $this->assertTrue($runner->status());
    $this->assertTrue($runner->stop());
    $this->assertFalse(Runner::statusByPid($pid));
  }

  /**
   * The status of running and exited processes.
   */
  public function testStatusByPid(): void {
    $this->assertTrue(Runner::statusByPid(getmypid()));
    $this->assertFalse(Runner::statusByPid($this->deadProcessId()));
  }

  /**
   * A runner without a command starts nothing.
   */
  public function testWithoutCommand(): void {
    $runner = new Runner();
    $this->assertNull($runner->getPid());
    $this->assertTrue($runner->start());
    $this->assertNull($runner->getPid());
  }

}
