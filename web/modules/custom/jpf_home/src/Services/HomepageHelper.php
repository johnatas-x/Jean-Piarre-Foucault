<?php

declare(strict_types=1);

namespace Drupal\jpf_home\Services;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Utility\Error;
use Drupal\jpf_store\Entity\BallEntityBase;
use Drupal\jpf_store\Services\Database;
use Drupal\jpf_store\Services\DatabaseInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Helper methods for homepage.
 */
class HomepageHelper implements HomepageHelperInterface {

  /*
   * PHPCS is not yet 100% compatible with PHP 8.4, so we are forced to ignore
   * the "Property hooks" as long as they are not supported.
   *
   * phpcs:disable
   */

  /**
   * The last record ID (the last draw).
   *
   * @var int|null
   */
  protected private(set) ?int $lastRecordId {
    get => $this->lastRecordId ??= $this->jpfDatabase->getLastRecordId();
  }

  /*
   * Re-enable PHPCS for the rest of the file.
   *
   * phpcs:enable
   */

  /**
   * The HomepageHelper constructor.
   *
   * @param \Drupal\jpf_store\Services\DatabaseInterface $jpfDatabase
   *   JPF database service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Entity type manager service.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   The logger channel factory.
   */
  public function __construct(
    #[Autowire(service: Database::class)]
    private readonly DatabaseInterface $jpfDatabase,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function getLastData(string $data_type, string $property = 'id'): array {
    return $this->getData($data_type, $property, $this->lastRecordId);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function nextPrediction(): array {
    // Linked to the upcoming draw ID (PredictForm, mockpred).
    return $this->getData('prediction', 'draw_id', (int) $this->lastRecordId + 1);
  }

  /**
   * Gets the balls and the lucky ball of an entity.
   *
   * @param string $data_type
   *   The data type.
   * @param string $property
   *   The entity property to load.
   * @param int|null $value
   *   The entity property value to load, NULL without draw.
   *
   * @return array{
   *   balls: list<int|null>,
   *   lucky: int|null,
   *   }
   *   Data to display.
   */
  private function getData(string $data_type, string $property, ?int $value): array {
    $data = [
      'balls' => [],
      'lucky' => NULL,
    ];

    // No draw yet, or optional entity type (e.g. prediction without jpf_algo).
    if ($value === NULL || !$this->entityTypeManager->hasDefinition($data_type)) {
      return $data;
    }

    try {
      $entities = $this->entityTypeManager
        ->getStorage($data_type)
        ->loadByProperties([$property => $value]);

      $entity = array_first($entities);

      if ($entity instanceof BallEntityBase) {
        $data['balls'] = $entity->balls();
        $data['lucky'] = $entity->lucky();
      }
    }
    catch (InvalidPluginDefinitionException|PluginNotFoundException $exception) {
      Error::logException($this->loggerFactory->get('jpf_home'), $exception);

      return $data;
    }

    return $data;
  }

}
