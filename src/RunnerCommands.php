<?php

namespace Drupal\advancedqueue_runner;

use Drupal\Core\Database\Connection;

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
   *   The number of jobs allowed to run at a time.
   * @param int $limit_jobs_set_all_queues
   *   Set to 1 to apply the limit to all queues together, else to each
   *   queue.
   *
   * @return string[]
   *   The commands, one per queue to process.
   */
  public function getCommands($queues, $drush_path, $root_path, $base_url, $limit_jobs_number, $limit_jobs_set_all_queues): array {
    $commands = [];
    $connection = $this->connection;
    if ($limit_jobs_set_all_queues == 1) {
      // Query the running jobs.
      $runningJob = $connection->query("SELECT count(job_id) FROM advancedqueue where state = 'Processing'")->fetchCol()[0];

      if ($runningJob < $limit_jobs_number) {
        foreach ($queues as $queue) {
          $command = sprintf($drush_path . ' --root=' . $root_path . ' --uri=' . $base_url . ' advancedqueue:queue:process ' . $queue);

          // Run the queued jobs.
          $jobs = $connection->query("SELECT count(job_id) FROM advancedqueue where queue_id = '$queue' and state = 'queued'")->fetchCol()[0];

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
        $command = sprintf($drush_path . ' --root=' . $root_path . ' --uri=' . $base_url . ' advancedqueue:queue:process ' . $queue);

        // Run the queued jobs.
        $jobs = $connection->query("SELECT count(job_id) FROM advancedqueue where queue_id = '$queue' and state = 'queued'")->fetchCol()[0];

        // Query the running jobs.
        $runningJob = $connection->query("SELECT count(job_id) FROM advancedqueue where queue_id = '$queue' and state = 'Processing'")->fetchCol()[0];

        // Based on the settings in Config form, to run another drush command
        // to trigger the runner.
        if ($jobs > 0 && $runningJob < $limit_jobs_number) {
          $commands[] = $command;
        }
      }
    }
    return $commands;
  }

}
