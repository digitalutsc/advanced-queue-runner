<?php

namespace Drupal\advancedqueue_runner_test\Form;

use Drupal\advancedqueue_runner\Classes\Runner;
use Drupal\advancedqueue_runner\Form\RunnerConfigForm;

/**
 * The runner settings form, starting a sleep process instead of the runner.
 *
 * The real runner script boots the site and polls the queues until it is
 * killed. Tests only need a process that stays alive until they stop it.
 */
class TestRunnerConfigForm extends RunnerConfigForm {

  /**
   * {@inheritdoc}
   */
  protected function startRunner() {
    return new Runner('sleep 120');
  }

}
