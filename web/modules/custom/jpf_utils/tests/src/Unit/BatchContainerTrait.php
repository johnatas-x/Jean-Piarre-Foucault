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
   *   The service (test double).
   * @param \Drupal\Core\Logger\LoggerChannelInterface|null $logger
   *   (optional) The logger channel returned by the logger factory, e.g. a
   *   mock expecting a log. Defaults to a stub.
   */
  protected function setUpBatchContainer(string $service_id, object $service, ?LoggerChannelInterface $logger = NULL): void {
    $logger ??= $this->createStub(LoggerChannelInterface::class);
    $logger_factory = $this->createStub(LoggerChannelFactoryInterface::class);
    $logger_factory->method('get')->willReturn($logger);

    $container = new ContainerBuilder();
    $container->set($service_id, $service);
    $container->set('logger.factory', $logger_factory);
    \Drupal::setContainer($container);
  }

}
