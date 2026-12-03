<?php

namespace Drupal\advancedqueue_runner\Form;

use Drupal\advancedqueue_runner\Classes\Runner;
use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Utility\Html;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Messenger\MessengerInterface;

/**
 * Class RunnerConfigForm definition.
 */
class RunnerConfigForm extends ConfigFormBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The messenger service.
   *
   * @var \Drupal\Core\Messenger\MessengerInterface
   */
  protected $messenger;

  /**
   * Constructs a RunnerConfigForm object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger service.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, MessengerInterface $messenger) {
    $this->entityTypeManager = $entity_type_manager;
    $this->messenger = $messenger;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('messenger')
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return [
      'advancedqueue_runner.settings',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'runner_config_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    global $base_url;
    $config = $this->config('advancedqueue_runner.settings');

    $form = [];
    $form['base_url'] = [
      '#type' => 'hidden',
      '#value' => $base_url,
    ];

    $runnerID = $config->get('runner-pid');
    $default = "Run";

    /** @var string $queue_str */
    $queue_str = '';
    if ($config->get('queues') !== NULL) {
      foreach ($config->get('queues') as $queue) {
        $queue_str .= Html::escape($queue) . "<br />";
      }
      $queue_str .= '';
    }
    if (isset($runnerID)) {
      $runner = new Runner();
      $runner->setPid($runnerID);
      if ($runner->status()) {
        // If the runner is running, show stop button.
        $default = "Stop";
        $form['runner'] = [
          '#type' => 'table',
          '#header' => [
            $this
              ->t('PID'),
            $this
              ->t('Advanced Queue(s)'),
            $this
              ->t('Interval'),
            $this
              ->t('Limit number of job(s)'),
            $this
              ->t('Environment variables (for Drush)'),
            $this
              ->t('Started since'),
            $this
              ->t('Status'),
          ],
          '#rows' => [
            'data' => [
              $config->get('runner-pid'),
              new FormattableMarkup($queue_str, []),
              $config->get('interval') . " second(s)",
              $config->get('limit-jobs-running') . ($config->get("enforce-limit-jobs-all-queues") == 1 ? " for the whole system." : " for each queue."),
              new FormattableMarkup("<ul>
                <li>Drush path: <code>" . Html::escape((string) $config->get('drush_path')) . "</code></li>
                <li>Site path: <code>" . Html::escape((string) $config->get('root_path')) . "</code></li>
                <li>HOME: <code>" . Html::escape((string) getenv("HOME")) . "</code></li>
              </ul>", []),
              new FormattableMarkup(date("F j, Y, g:i a", $config->get('started_at')) . (($config->get("auto-restart-in-cron") == 1) ? "<br />(Re-run automatically when cron runs, if interupted)" : ""), []),
              $this->t('<p>Active</p>'),
            ],
          ],
        ];
      }
      else {
        // If not running, remove the PID.
        $config->set('runner-pid', NULL);
        $config->save();
        $this->messenger()->addMessage($this->t('Sorry, the Advanced Queue Runner is not currently running. Please refresh the page to start it again.'), 'error');
        return $form;
      }
    }
    else {
      $queues = $this->entityTypeManager->getStorage('advancedqueue_queue')->getQuery()->execute();
      foreach ($queues as $key => $value) {
        $queues[$key] = $value . " <a href='/admin/config/system/queues/jobs/$key' target='_blank'>&#9432;</a>";
      }
      $form['drush-path'] = [
        '#type' => 'textfield',
        '#title' => $this
          ->t('Drush Path:'),
        '#required' => TRUE,
        '#default_value' => ($config->get("drush_path") !== NULL) ? $config->get("drush_path") : "",
        '#description' => $this->t('For example: <code>/var/www/html/drupal/vendor/drush/drush/drush</code>'),
      ];
      $form['root-path'] = [
        '#type' => 'textfield',
        '#title' => $this
          ->t('Root Path:'),
        '#required' => TRUE,
        '#default_value' => ($config->get("root_path") !== NULL) ? $config->get("root_path") : "",
        '#description' => $this->t('For example: <code>/var/www/html/drupal</code>'),
      ];

      $form['included-queues'] = [
        '#type' => 'checkboxes',
        '#name' => 'queues',
        '#title' => $this->t('Select which queue(s) to run:'),
        '#required' => TRUE,
        '#options' => $queues,
        '#default_value' => ($config->get("queues") !== NULL) ? $config->get("queues") : ["default" => "default"],
      ];
      $form['interval'] = [
        '#type' => 'number',
        '#title' => $this
          ->t('Interval:'),
        '#description' => new FormattableMarkup('In second(s). ', []),
        '#default_value' => ($config->get("interval") !== NULL) ? $config->get("interval") : 5,
        '#required' => TRUE,
      ];
      $form['auto-restart-in-cron'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Enable re-run automatically the runner when cron runs if the runner were interupted (ie. server reboot).'),
        '#default_value' => ($config->get("auto-restart-in-cron") !== NULL) ? $config->get("auto-restart-in-cron") : 0,
      ];

      $form['limit-jobs-running'] = [
        '#type' => 'number',
        '#title' => $this
          ->t('Limit the number of job(s) of each queue running at a time:'),
        '#description' => new FormattableMarkup('Limiting the number of jobs running at a time for each queue. Enter -1 for no limit.', []),
        '#default_value' => ($config->get("limit-jobs-running") !== NULL) ? $config->get("limit-jobs-running") : 1,
        '#required' => TRUE,
      ];

      $form['enforce-limit-jobs-all-queues'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Enforce the above limit of jobs running as total of jobs running at a time in the whole system.'),
        '#default_value' => ($config->get("enforce-limit-jobs-all-queues") !== NULL) ? $config->get("enforce-limit-jobs-all-queues") : 0,
      ];
    }
    $form['submit'] = [
      '#type' => 'submit',
      '#value' => new FormattableMarkup($default, []),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    parent::submitForm($form, $form_state);

    // Ensure the HOME enviroment variable is set.
    advancedqueue_runner_set_environment_home();

    // Get existing config.
    $configFactory = $this->configFactory->getEditable('advancedqueue_runner.settings');
    if (!empty($form_state->getValues()['base_url'])) {
      $configFactory->set('base_url', $form_state->getValues()['base_url']);
    }

    if (!empty($form_state->getValues()['drush-path'])) {
      $configFactory->set('drush_path', $form_state->getValues()['drush-path']);
    }

    if (!empty($form_state->getValues()['root-path'])) {
      $configFactory->set('root_path', $form_state->getValues()['root-path']);
    }

    // The checkboxes are only on the start form; an unchecked box is 0.
    if (isset($form_state->getValues()['auto-restart-in-cron'])) {
      $configFactory->set('auto-restart-in-cron', $form_state->getValues()['auto-restart-in-cron']);
    }

    if (isset($form_state->getValues()['enforce-limit-jobs-all-queues'])) {
      $configFactory->set('enforce-limit-jobs-all-queues', $form_state->getValues()['enforce-limit-jobs-all-queues']);
    }

    $runnerID = $configFactory->get('runner-pid');

    if (!isset($runnerID)) {
      // Start the runner.
      $configFactory->set('queues', array_filter($form_state->getValues()['included-queues']));
      $configFactory->set('interval', $form_state->getValues()['interval']);
      $configFactory->set('limit-jobs-running', $form_state->getValues()['limit-jobs-running']);
      $configFactory->set('started_at', time());
      // Save the config.
      $configFactory->save();

      $process = $this->startRunner();
      $my_pid = $process->getPid();
      $status = $process->status();

      if ($status) {
        $this->messenger()->addMessage($this->t('The Runner is now active.'));
        $configFactory->set('runner-pid', $my_pid);
      }
    }
    else {
      // Stop runner.
      $runner = new Runner();
      $runner->setPid($runnerID);
      if ($runner->stop()) {
        // Forget the stopped runner, so that cron does not restart it.
        $configFactory->set('runner-pid', NULL);
      }
    }

    // Save the config.
    $configFactory->save();
  }

  /**
   * Starts the runner script in the background.
   *
   * @return \Drupal\advancedqueue_runner\Classes\Runner
   *   The started runner process.
   */
  protected function startRunner() {
    return new Runner('php ' . __DIR__ . '/../Scripts/jobs.php');
  }

}
