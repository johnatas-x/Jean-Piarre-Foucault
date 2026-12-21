<?php

declare(strict_types=1);

namespace Drupal\jpf_home\Services;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Utility\Error;
use Drupal\jpf_store\Entity\BallEntityBase;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\Database;
use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\jpf_utils\Enum\Days;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Helper methods for homepage.
 */
class HomepageHelper implements HomepageHelperInterface {

  /**
   * Date columns of a draw record.
   */
  private const array DATE_PARTS = ['year', 'month', 'day'];

  /**
   * Number of days in a week.
   */
  private const int DAYS_PER_WEEK = 7;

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

  /**
   * The last draw date and version, FALSE if no valid draw.
   *
   * @var array{date: \DateTimeImmutable, version: \Drupal\jpf_store\Enum\Versions|null}|false
   */
  protected private(set) array|false $lastDraw {
    get => $this->lastDraw ??= $this->loadLastDraw();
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
    return $this->getData('prediction', 'draw_id', (int) $this->lastRecordId + 1);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function lastDrawTimestamp(): ?int {
    return $this->lastDraw === FALSE
      ? NULL
      : $this->lastDraw['date']->getTimestamp();
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function nextDrawTimestamp(): ?int {
    if ($this->lastDraw === FALSE) {
      return NULL;
    }

    $last_date = $this->lastDraw['date'];
    $draw_days = $this->lastDraw['version']?->drawDays() ?? [];

    $next_date = range(1, self::DAYS_PER_WEEK)
      |> (static fn (array $offsets): array => array_map(
        static fn (int $offset): \DateTimeImmutable => $last_date->modify("+$offset day"),
        $offsets,
      ))
      |> (static fn (array $dates): ?\DateTimeImmutable => array_find(
        $dates,
        static fn (\DateTimeImmutable $date): bool => in_array(
          Days::tryFrom($date->format('l')),
          $draw_days,
          TRUE,
        ),
      ));

    return $next_date?->getTimestamp();
  }

  /**
   * Load the last draw date and version.
   *
   * @return array{date: \DateTimeImmutable, version: \Drupal\jpf_store\Enum\Versions|null}|false
   *   The last draw date (midnight, site timezone) and version, FALSE if none.
   */
  private function loadLastDraw(): array|false {
    $record = $this->jpfDatabase->getLastRecord();

    if (!is_array($record)) {
      return FALSE;
    }

    $is_valid_part = static fn (string $part): bool => is_numeric($record[$part] ?? NULL);

    if (!array_all(self::DATE_PARTS, $is_valid_part)) {
      return FALSE;
    }

    return [
      'date' => new \DateTimeImmutable('today')->setDate(
        (int) $record['year'],
        (int) $record['month'],
        (int) $record['day'],
      ),
      'version' => Versions::tryFrom((string) ($record['version'] ?? '')),
    ];
  }

  /**
   * Get Homepage data.
   *
   * @param string $data_type
   *   The data type.
   * @param string $property
   *   The entity property to load.
   * @param int|null $value
   *   The entity property value to load.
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

    // Optional entity types (e.g. prediction without jpf_algo).
    if (!$this->entityTypeManager->hasDefinition($data_type)) {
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
