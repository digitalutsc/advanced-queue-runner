<?php

namespace Drupal\Tests\advancedqueue_runner\Traits;

use Drupal\advancedqueue_runner\Classes\Runner;

/**
 * Starts short-lived stand-in processes and kills them after the test.
 */
trait RunnerProcessTrait {

  /**
   * The IDs of the processes to kill when the test ends.
   *
   * @var int[]
   */
  protected $processIds = [];

  /**
   * Starts a background sleep process, as the runner starts its script.
   *
   * @return int
   *   The process ID.
   */
  protected function startSleepProcess(): int {
    $runner = new Runner('sleep 120');
    $pid = $runner->getPid();
    $this->processIds[] = $pid;
    return $pid;
  }

  /**
   * Returns the ID of a process that has exited.
   *
   * @return int
   *   The process ID.
   */
  protected function deadProcessId(): int {
    $pid = $this->startSleepProcess();
    $runner = new Runner();
    $runner->setPid($pid);
    $this->assertTrue($runner->stop());
    return $pid;
  }

  /**
   * Kills the given processes and those started by the test.
   *
   * @param array $pids
   *   More process IDs, for example the one stored in the settings.
   */
  protected function killProcesses(array $pids = []): void {
    foreach (array_unique(array_filter(array_merge($this->processIds, $pids))) as $pid) {
      if (Runner::statusByPid((int) $pid)) {
        exec('kill ' . (int) $pid);
      }
    }
    $this->processIds = [];
  }

}
