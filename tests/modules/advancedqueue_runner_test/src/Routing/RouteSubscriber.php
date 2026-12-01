<?php

namespace Drupal\advancedqueue_runner_test\Routing;

use Drupal\advancedqueue_runner_test\Form\TestRunnerConfigForm;
use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Serves the runner settings form with the test form class.
 */
class RouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection) {
    $route = $collection->get('advancedqueue_runner.runner_config_form');
    if ($route) {
      $route->setDefault('_form', TestRunnerConfigForm::class);
    }
  }

}
