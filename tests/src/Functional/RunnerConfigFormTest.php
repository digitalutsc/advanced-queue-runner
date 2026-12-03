<?php

namespace Drupal\Tests\advancedqueue_runner\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\advancedqueue_runner\Traits\RunnerProcessTrait;
use Drupal\advancedqueue\Entity\Queue;
use Drupal\advancedqueue_runner\Classes\Runner;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the runner settings form: access, start, status and stop.
 *
 * The test module serves the form with a class that starts a sleep process
 * instead of the runner script.
 *
 * @group advancedqueue_runner
 */
#[RunTestsInSeparateProcesses]
class RunnerConfigFormTest extends BrowserTestBase {

  use RunnerProcessTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['advancedqueue_runner', 'advancedqueue_runner_test'];

  /**
   * The form's path.
   *
   * @var string
   */
  protected $path = 'admin/config/advancedqueue/runner';

  /**
   * A user who may configure the site.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $admin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    Queue::create([
      'id' => 'fits',
      'label' => 'FITS',
      'backend' => 'database',
      'backend_configuration' => ['lease_time' => 300],
      'processor' => 'cron',
      'processing_time' => 90,
    ])->save();
    $this->admin = $this->drupalCreateUser([
      'access administration pages',
      'administer site configuration',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->killProcesses([$this->settings()->get('runner-pid')]);
    parent::tearDown();
  }

  /**
   * Returns the runner settings as stored now.
   *
   * @return \Drupal\Core\Config\ImmutableConfig
   *   The settings.
   */
  protected function settings() {
    $this->container->get('config.factory')->reset('advancedqueue_runner.settings');
    return $this->config('advancedqueue_runner.settings');
  }

  /**
   * Fills in and submits the start form.
   *
   * @param array $edit
   *   Values to change from the defaults used here.
   */
  protected function startRunner(array $edit = []): void {
    $this->drupalGet($this->path);
    $this->submitForm($edit + [
      'drush-path' => '/var/www/drupal/vendor/drush/drush/drush',
      'root-path' => '/var/www/drupal',
      'included-queues[default]' => FALSE,
      'included-queues[fits]' => TRUE,
      'interval' => '10',
      'limit-jobs-running' => '2',
      'auto-restart-in-cron' => TRUE,
      'enforce-limit-jobs-all-queues' => TRUE,
    ], 'Run');
  }

  /**
   * Only users who may configure the site reach the form.
   */
  public function testAccess(): void {
    $this->drupalGet($this->path);
    $this->assertSession()->statusCodeEquals(403);

    // The form sets the program the runner executes: a user who may only see
    // the administration pages must not reach it.
    $this->drupalLogin($this->drupalCreateUser(['access administration pages']));
    $this->drupalGet($this->path);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->admin);
    $this->drupalGet($this->path);
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalGet('admin/config/system');
    $this->assertSession()->linkByHrefExists($this->path);
  }

  /**
   * The start form and its defaults.
   */
  public function testStartForm(): void {
    $this->drupalLogin($this->admin);
    $this->drupalGet($this->path);
    $session = $this->assertSession();
    $session->fieldValueEquals('drush-path', '');
    $session->fieldValueEquals('root-path', '');
    $session->checkboxChecked('included-queues[default]');
    $session->checkboxNotChecked('included-queues[fits]');
    $session->fieldValueEquals('interval', '5');
    $session->fieldValueEquals('limit-jobs-running', '1');
    $session->checkboxNotChecked('auto-restart-in-cron');
    $session->checkboxNotChecked('enforce-limit-jobs-all-queues');
    $session->linkByHrefExists('/admin/config/system/queues/jobs/fits');
    $session->buttonExists('Run');
    $session->buttonNotExists('Stop');

    // The required fields.
    $this->submitForm(['included-queues[default]' => FALSE], 'Run');
    $session->pageTextContains('Drush Path: field is required.');
    $session->pageTextContains('Root Path: field is required.');
    $session->pageTextContains('Select which queue(s) to run: field is required.');
    $this->assertNull($this->settings()->get('runner-pid'));
  }

  /**
   * Starting stores the settings and the PID, stopping ends the process.
   */
  public function testStartAndStop(): void {
    $this->drupalLogin($this->admin);
    $this->startRunner();
    $session = $this->assertSession();
    $session->pageTextContains('The Runner is now active.');

    $settings = $this->settings();
    $pid = $settings->get('runner-pid');
    $this->assertIsInt($pid);
    $this->assertTrue(Runner::statusByPid($pid));
    $this->assertSame(['fits' => 'fits'], $settings->get('queues'));
    $this->assertSame(10, $settings->get('interval'));
    $this->assertSame(2, $settings->get('limit-jobs-running'));
    $this->assertSame(1, $settings->get('auto-restart-in-cron'));
    $this->assertSame(1, $settings->get('enforce-limit-jobs-all-queues'));
    $this->assertSame('/var/www/drupal/vendor/drush/drush/drush', $settings->get('drush_path'));
    $this->assertSame('/var/www/drupal', $settings->get('root_path'));
    $this->assertSame($this->baseUrl, $settings->get('base_url'));
    $this->assertEqualsWithDelta(time(), $settings->get('started_at'), 60);

    // The status table replaces the start form.
    $session->elementTextEquals('css', 'table tbody tr td:nth-child(1)', (string) $pid);
    $session->elementTextEquals('css', 'table tbody tr td:nth-child(2)', 'fits');
    $session->elementTextEquals('css', 'table tbody tr td:nth-child(3)', '10 second(s)');
    $session->elementTextEquals('css', 'table tbody tr td:nth-child(4)', '2 for the whole system.');
    $session->elementTextContains('css', 'table tbody tr td:nth-child(5)', 'Drush path: /var/www/drupal/vendor/drush/drush/drush');
    $session->elementTextContains('css', 'table tbody tr td:nth-child(5)', 'Site path: /var/www/drupal');
    $session->elementTextContains('css', 'table tbody tr td:nth-child(6)', 'Re-run automatically when cron runs');
    $session->elementTextEquals('css', 'table tbody tr td:nth-child(7)', 'Active');
    $session->fieldNotExists('drush-path');
    $session->buttonNotExists('Run');

    $this->submitForm([], 'Stop');
    $this->assertFalse(Runner::statusByPid($pid));
    $this->assertNull($this->settings()->get('runner-pid'));
    // The start form is back, without an error.
    $session->pageTextNotContains('not currently running');
    $session->buttonExists('Run');
    $session->fieldValueEquals('drush-path', '/var/www/drupal/vendor/drush/drush/drush');
    $session->checkboxChecked('included-queues[fits]');
    $session->checkboxNotChecked('included-queues[default]');
    $session->fieldValueEquals('interval', '10');
  }

  /**
   * Unchecked options are saved as unchecked.
   */
  public function testUncheckOptions(): void {
    $this->config('advancedqueue_runner.settings')
      ->set('auto-restart-in-cron', 1)
      ->set('enforce-limit-jobs-all-queues', 1)
      ->save();
    $this->drupalLogin($this->admin);
    $this->drupalGet($this->path);
    $this->assertSession()->checkboxChecked('auto-restart-in-cron');
    $this->assertSession()->checkboxChecked('enforce-limit-jobs-all-queues');

    $this->startRunner([
      'auto-restart-in-cron' => FALSE,
      'enforce-limit-jobs-all-queues' => FALSE,
      'limit-jobs-running' => '3',
    ]);
    $settings = $this->settings();
    $this->assertSame(0, $settings->get('auto-restart-in-cron'));
    $this->assertSame(0, $settings->get('enforce-limit-jobs-all-queues'));
    $this->assertSession()->elementTextEquals('css', 'table tbody tr td:nth-child(4)', '3 for each queue.');
    $this->assertSession()->elementTextNotContains('css', 'table tbody tr td:nth-child(6)', 'Re-run automatically');
  }

  /**
   * The status table shows the stored settings as text.
   */
  public function testStatusEscaped(): void {
    $pid = $this->startSleepProcess();
    $this->config('advancedqueue_runner.settings')
      ->set('runner-pid', $pid)
      ->set('queues', ['<em>queue</em>' => '<em>queue</em>'])
      ->set('drush_path', '<script>alert("drush")</script>')
      ->set('root_path', '<b>root</b>')
      ->set('started_at', 1744739747)
      ->set('limit-jobs-running', 1)
      ->save();
    $this->drupalLogin($this->admin);
    $this->drupalGet($this->path);
    $session = $this->assertSession();
    $session->elementTextEquals('css', 'table tbody tr td:nth-child(1)', (string) $pid);
    $session->elementTextEquals('css', 'table tbody tr td:nth-child(2)', '<em>queue</em>');
    $session->elementTextContains('css', 'table tbody tr td:nth-child(5)', 'Drush path: <script>alert("drush")</script>');
    $session->elementTextContains('css', 'table tbody tr td:nth-child(5)', 'Site path: <b>root</b>');
    $session->elementTextContains('css', 'table tbody tr td:nth-child(6)', 'April 1');
    $session->elementTextContains('css', 'table tbody tr td:nth-child(6)', ', 2025, ');
    $session->elementNotExists('css', 'table em, table script, table b');
  }

  /**
   * A runner that is no longer running is forgotten, with a message.
   */
  public function testRunnerGone(): void {
    $this->config('advancedqueue_runner.settings')
      ->set('runner-pid', $this->deadProcessId())
      ->save();
    $this->drupalLogin($this->admin);
    $this->drupalGet($this->path);
    $this->assertSession()->pageTextContains('Sorry, the Advanced Queue Runner is not currently running. Please refresh the page to start it again.');
    $this->assertNull($this->settings()->get('runner-pid'));
    $this->drupalGet($this->path);
    $this->assertSession()->buttonExists('Run');
  }

}
