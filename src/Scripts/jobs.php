<?php
// @codingStandardsIgnoreFile

/**
 * @file
 * Description of Advanced Queue Runner Job.
 */

use React\EventLoop\Loop;
use React\ChildProcess\Process;
use Symfony\Component\HttpFoundation\Request;
use Drupal\Core\Routing\RouteObjectInterface;
use Symfony\Component\Routing\Route;
use Drupal\Core\DrupalKernel;
use Drupal\Core\Site\Settings;
use Drupal\advancedqueue_runner\RunnerCommands;

$autoloader = require $_SERVER['PWD'] . '/../vendor/autoload.php';

/**
 * Run drush command with ReactPHP components.
 *
 * @param string $command
 *   The linux command to execute.
 */
function drush_advancedqueue(string $command): void {
  // https://mglaman.dev/blog/using-reactphp-run-drupal-tasks.
  $process = new Process($command);
  $process->start();

  $process->on('exit', function ($exitCode) use ($command) {

  });
  $process->stdout->on('data', function ($chunk) use ($command) {

  });
  $process->stderr->on('data', function ($chunk) use ($command) {

  });
  // Logging error message if there is.
  $process->stdout->on('error', function (\Exception $e) use ($command) {
    // Log an error.
    $msg = "Error with" . $e->getMessage();

    // Log the message to Recent Log Message console.
    \Drupal::logger("advancedqueue_runner")->error($msg);
  });
  $process->stderr->on('error', function (\Exception $e) use ($command) {
    // Log an error.
    $msg = "ReactPHP Eventloop - stderr Error with" . $e->getMessage();

    // Log the message to Recent Log Message console.
    \Drupal::logger("advancedqueue_runner")->error($msg);
  });
}

$request = Request::createFromGlobals();
$request->attributes->set(
  RouteObjectInterface::ROUTE_OBJECT,
  new Route('<none>')
);
$request->attributes->set(
  RouteObjectInterface::ROUTE_NAME,
  '<none>'
);

// Load Drupal kernel.
$kernel = new DrupalKernel('prod', $autoloader);
$kernel::bootEnvironment();
$kernel->setSitePath('sites/default');
Settings::initialize($kernel->getAppRoot(), $kernel->getSitePath(), $autoloader);
$kernel->boot();
$kernel->preHandle($request);

// Get configuration setup in /admin/config/advancedqueue/runner.
$config = \Drupal::config('advancedqueue_runner.settings');
$queues = $config->get('queues');
$interval = $config->get('interval');
$mode = $config->get('mode');
$base_url = $config->get('base_url');
$drush_path = $config->get('drush_path');
$root_path = $config->get('root_path');
$limit_jobs_number = $config->get('limit-jobs-running');
$limit_jobs_set_all_queues = $config->get("enforce-limit-jobs-all-queues");

// Run EventLoop.
$loop = Loop::get();
$loop->addPeriodicTimer($interval, function () use ($queues, $mode, $base_url, $kernel, $drush_path, $root_path) {
  try {
    $config = \Drupal::config('advancedqueue_runner.settings');
    $limit_jobs_number = $config->get('limit-jobs-running');
    $limit_jobs_set_all_queues = $config->get("enforce-limit-jobs-all-queues");

    // Connect to Drupal database
    $connection = $kernel->getContainer()->get('database');

    // Based on the settings in Config form, to run another drush command to trigger the runner.
    $runner_commands = new RunnerCommands($connection);
    foreach ($runner_commands->getCommands($queues, $drush_path, $root_path, $base_url, $limit_jobs_number, $limit_jobs_set_all_queues) as $command) {
      drush_advancedqueue($command);
    }
  }
  catch (\Exception $e) {
    \Drupal::logger("advancedqueue_runner")->error($e->getMessage());
  }
});
$loop->run();
