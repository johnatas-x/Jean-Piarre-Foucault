<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * Sets up the container used by static batch callbacks in unit tests.
 *
 * Must be used in a \PHPUnit\Framework\TestCase subclass.
 */
trait BatchContainerTrait {

  /**
   * Registers the batch service and a logger factory in a new container.
   *
   * @param string $service_id
   *   The service ID called by the batch.
   * @param object $service
   *   The service (mock).
   *
   * @return \Drupal\Core\Logger\LoggerChannelInterface
   *   The logger channel mock returned by the logger factory.
   */
  protected function setUpBatchContainer(string $service_id, object $service): LoggerChannelInterface {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->method('get')->willReturn($logger);

    $container = new ContainerBuilder();
    $container->set($service_id, $service);
    $container->set('logger.factory', $logger_factory);
    \Drupal::setContainer($container);

    return $logger;
  }

}
