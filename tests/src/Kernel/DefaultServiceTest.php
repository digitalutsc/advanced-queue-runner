<?php

namespace Drupal\Tests\advancedqueue_runner\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\advancedqueue\Entity\Queue;
use Drupal\advancedqueue\Job;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the advancedqueue_runner.default service.
 *
 * @group advancedqueue_runner
 */
#[RunTestsInSeparateProcesses]
class DefaultServiceTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'advancedqueue',
    'advancedqueue_test',
    'advancedqueue_runner',
  ];

  /**
   * The service counts the queued jobs of a queue.
   */
  public function testCountJob(): void {
    $this->installSchema('advancedqueue', ['advancedqueue']);
    $this->installConfig(['advancedqueue']);
    $queue = Queue::load('default');
    $queue->enqueueJob(Job::create('simple', ['n' => 1]));
    $queue->enqueueJob(Job::create('simple', ['n' => 2]));
    $queue->enqueueJob(Job::create('simple', ['n' => 3]));
    $queue->getBackend()->claimJob();

    $service = $this->container->get('advancedqueue_runner.default');
    $this->assertSame(2, (int) $service->countJob('default'));
  }

}
