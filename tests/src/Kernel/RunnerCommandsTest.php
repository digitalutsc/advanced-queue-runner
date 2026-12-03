<?php

namespace Drupal\Tests\advancedqueue_runner\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\advancedqueue\Entity\Queue;
use Drupal\advancedqueue\Job;
use Drupal\advancedqueue_runner\RunnerCommands;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests which queues the runner processes on each tick, and the commands.
 *
 * @group advancedqueue_runner
 */
#[RunTestsInSeparateProcesses]
class RunnerCommandsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'advancedqueue',
    'advancedqueue_test',
    'advancedqueue_runner',
  ];

  /**
   * The runner's queues, as the settings form stores them.
   *
   * @var string[]
   */
  protected $queues = [
    'default' => 'default',
    'fits' => 'fits',
    'triplestore' => 'triplestore',
  ];

  /**
   * A script that prints its arguments, one per line, if one was written.
   *
   * @var string|null
   */
  protected $script;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('advancedqueue', ['advancedqueue']);
    $this->installConfig(['advancedqueue']);
    foreach (['fits', 'triplestore', 'unused'] as $id) {
      Queue::create([
        'id' => $id,
        'label' => $id,
        'backend' => 'database',
        'backend_configuration' => ['lease_time' => 300],
        'processor' => 'cron',
        'processing_time' => 90,
      ])->save();
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if ($this->script && file_exists($this->script)) {
      unlink($this->script);
    }
    parent::tearDown();
  }

  /**
   * Adds jobs to a queue and claims some of them.
   *
   * @param string $queue_id
   *   The queue ID.
   * @param int $queued
   *   The number of jobs left queued.
   * @param int $processing
   *   The number of jobs claimed (state "processing").
   */
  protected function addJobs(string $queue_id, int $queued, int $processing = 0): void {
    $queue = Queue::load($queue_id);
    for ($i = 0; $i < $queued + $processing; $i++) {
      $queue->enqueueJob(Job::create('simple', ['n' => $i]));
    }
    for ($i = 0; $i < $processing; $i++) {
      $this->assertNotNull($queue->getBackend()->claimJob());
    }
  }

  /**
   * Returns the IDs of the queues the runner starts a command for.
   *
   * @param int $limit
   *   The limit-jobs-running setting.
   * @param int $all_queues
   *   The enforce-limit-jobs-all-queues setting.
   *
   * @return string[]
   *   The queue IDs, the last argument of each command.
   */
  protected function queuesToProcess(int $limit, int $all_queues): array {
    $commands = (new RunnerCommands($this->container->get('database')))
      ->getCommands($this->queues, '/var/www/fjt/vendor/drush/drush/drush', '/var/www/fjt', 'https://fjt.digital.utsc.utoronto.ca', $limit, $all_queues);
    $queues = [];
    foreach ($commands as $command) {
      $this->assertStringContainsString(' advancedqueue:queue:process ', $command);
      $queues[] = trim(substr($command, strrpos($command, ' ') + 1), "'");
    }
    return $queues;
  }

  /**
   * Nothing is processed while the queues are empty.
   */
  public function testEmptyQueues(): void {
    $this->addJobs('unused', 3);
    $this->assertSame([], $this->queuesToProcess(1, 0));
    $this->assertSame([], $this->queuesToProcess(1, 1));
  }

  /**
   * The limit applies to each queue on its own.
   */
  public function testLimitPerQueue(): void {
    $this->addJobs('default', 1);
    $this->addJobs('fits', 2, 1);
    $this->addJobs('triplestore', 0, 1);
    // Fits already runs one job: only default gets a command.
    $this->assertSame(['default'], $this->queuesToProcess(1, 0));
    $this->assertSame(['default', 'fits'], $this->queuesToProcess(2, 0));
    // A limit of zero processes nothing.
    $this->assertSame([], $this->queuesToProcess(0, 0));
  }

  /**
   * The limit applies to the jobs running in all queues together.
   */
  public function testLimitAllQueues(): void {
    $this->addJobs('default', 1);
    $this->addJobs('fits', 2);
    // A job running in a queue the runner doesn't process counts too.
    $this->addJobs('unused', 0, 1);
    $this->assertSame([], $this->queuesToProcess(1, 1));
    $this->assertSame(['default', 'fits'], $this->queuesToProcess(2, 1));
  }

  /**
   * A limit of -1 means no limit, as the settings form says.
   */
  public function testNoLimit(): void {
    $this->addJobs('default', 1);
    $this->addJobs('fits', 2, 3);
    $this->assertSame(['default', 'fits'], $this->queuesToProcess(-1, 0));
    $this->assertSame(['default', 'fits'], $this->queuesToProcess(-1, 1));
  }

  /**
   * The command for a production site's settings.
   */
  public function testCommand(): void {
    $this->addJobs('fits', 1);
    $commands = (new RunnerCommands($this->container->get('database')))
      ->getCommands(['fits' => 'fits'], '/var/www/fjt/vendor/drush/drush/drush', '/var/www/fjt', 'https://fjt.digital.utsc.utoronto.ca', 2, 1);
    $this->assertCount(1, $commands);
    $this->assertSame(
      [
        '/var/www/fjt/vendor/drush/drush/drush',
        '--root=/var/www/fjt',
        '--uri=https://fjt.digital.utsc.utoronto.ca',
        'advancedqueue:queue:process',
        'fits',
      ],
      $this->shellWords($commands[0])
    );
  }

  /**
   * Paths and URLs reach Drush as one argument each, whatever they contain.
   */
  public function testCommandArguments(): void {
    $this->addJobs('fits', 1);
    $this->script = sys_get_temp_dir() . '/advancedqueue_runner_args_' . getmypid() . '.sh';
    file_put_contents($this->script, "#!/bin/sh\nfor arg in \"\$@\"; do printf '%s\\n' \"\$arg\"; done\n");
    chmod($this->script, 0755);

    $root = "/var/www/my site/it's \$(touch /tmp/x)";
    $uri = 'https://example.com/a%20b;echo injected';
    $commands = (new RunnerCommands($this->container->get('database')))
      ->getCommands(['fits' => 'fits'], $this->script, $root, $uri, 1, 0);
    $this->assertCount(1, $commands);
    exec($commands[0], $output, $status);
    $this->assertSame(0, $status);
    $this->assertSame([
      '--root=' . $root,
      '--uri=' . $uri,
      'advancedqueue:queue:process',
      'fits',
    ], $output);
  }

  /**
   * Splits a command into its words, as the shell does.
   *
   * @param string $command
   *   The command.
   *
   * @return string[]
   *   The words.
   */
  protected function shellWords(string $command): array {
    exec('for arg in ' . $command . '; do printf "%s\n" "$arg"; done', $output);
    return $output;
  }

}
