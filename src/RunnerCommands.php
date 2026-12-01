<?php

namespace Drupal\advancedqueue_runner;

use Drupal\Core\Database\Connection;
use Drupal\advancedqueue\Job;

/**
 * Decides which queues the runner processes on each tick.
 *
 * The runner script (src/Scripts/jobs.php) calls getCommands() on every
 * interval and starts each returned Drush command in the background.
 */
class RunnerCommands {

  /**
   * The database connection.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $connection;

  /**
   * Constructs a RunnerCommands object.
   *
   * @param \Drupal\Core\Database\Connection $connection
   *   The database connection.
   */
  public function __construct(Connection $connection) {
    $this->connection = $connection;
  }

  /**
   * Returns the Drush commands to start on this tick.
   *
   * @param array $queues
   *   The IDs of the queues the runner processes.
   * @param string $drush_path
   *   The path of the Drush executable.
   * @param string $root_path
   *   The Drupal root.
   * @param string $base_url
   *   The site URI.
   * @param int $limit_jobs_number
   *   The number of jobs allowed to run at a time, -1 for no limit.
   * @param int $limit_jobs_set_all_queues
   *   Set to 1 to apply the limit to all queues together, else to each
   *   queue.
   *
   * @return string[]
   *   The commands, one per queue to process.
   */
  public function getCommands($queues, $drush_path, $root_path, $base_url, $limit_jobs_number, $limit_jobs_set_all_queues): array {
    $commands = [];
    // The settings form says: "Enter -1 for no limit".
    $no_limit = $limit_jobs_number < 0;
    if ($limit_jobs_set_all_queues == 1) {
      // Query the running jobs.
      $runningJob = $this->countJobs(Job::STATE_PROCESSING);

      if ($no_limit || $runningJob < $limit_jobs_number) {
        foreach ($queues as $queue) {
          $command = static::buildCommand($drush_path, $root_path, $base_url, $queue);

          // Run the queued jobs.
          $jobs = $this->countJobs(Job::STATE_QUEUED, $queue);

          // Based on the settings in Config form, to run another drush command
          // to trigger the runner.
          if ($jobs > 0) {
            $commands[] = $command;
          }
        }
      }
    }
    else {
      foreach ($queues as $queue) {
        $command = static::buildCommand($drush_path, $root_path, $base_url, $queue);

        // Run the queued jobs.
        $jobs = $this->countJobs(Job::STATE_QUEUED, $queue);

        // Query the running jobs.
        $runningJob = $this->countJobs(Job::STATE_PROCESSING, $queue);

        // Based on the settings in Config form, to run another drush command
        // to trigger the runner.
        if ($jobs > 0 && ($no_limit || $runningJob < $limit_jobs_number)) {
          $commands[] = $command;
        }
      }
    }
    return $commands;
  }

  /**
   * Builds the Drush command that processes a queue.
   *
   * @param string $drush_path
   *   The path of the Drush executable.
   * @param string $root_path
   *   The Drupal root.
   * @param string $base_url
   *   The site URI.
   * @param string $queue
   *   The queue ID.
   *
   * @return string
   *   The shell command, each value quoted as one argument.
   */
  public static function buildCommand($drush_path, $root_path, $base_url, $queue): string {
    return escapeshellarg((string) $drush_path)
      . ' --root=' . escapeshellarg((string) $root_path)
      . ' --uri=' . escapeshellarg((string) $base_url)
      . ' advancedqueue:queue:process ' . escapeshellarg((string) $queue);
  }

  /**
   * Counts the jobs in a state.
   *
   * @param string $state
   *   The job state, one of the Job::STATE_* constants.
   * @param string|null $queue
   *   The queue ID, or NULL for all queues.
   *
   * @return int
   *   The number of jobs.
   */
  protected function countJobs(string $state, ?string $queue = NULL): int {
    $query = $this->connection->select('advancedqueue', 'a')
      ->condition('a.state', $state);
    if ($queue !== NULL) {
      $query->condition('a.queue_id', $queue);
    }
    return (int) $query->countQuery()->execute()->fetchField();
  }

}
