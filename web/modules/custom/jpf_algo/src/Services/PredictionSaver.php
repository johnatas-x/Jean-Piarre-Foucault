<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Services;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\DatabaseExceptionWrapper;
use Drupal\jpf_algo\Entity\Prediction;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;

/**
 * Saves the predictions (Python engines and mockpred command).
 */
final readonly class PredictionSaver implements PredictionSaverInterface {

  /**
   * The PredictionSaver constructor.
   *
   * @param \Drupal\Core\Database\Connection $databaseConnection
   *   The database connection.
   * @param \Drupal\Core\Cache\CacheTagsInvalidatorInterface $cacheTagsInvalidator
   *   The cache tags invalidator.
   */
  public function __construct(
    private Connection $databaseConnection,
    private CacheTagsInvalidatorInterface $cacheTagsInvalidator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function save(Versions $version, int $draw_id, array $balls, ?int $lucky, ?array $weights = NULL): void {
    $fields = [
      'draw_id' => $draw_id,
      'version' => $version->value,
      'weights' => $this->encodeWeights($weights),
      Balls::Lucky->columnName() => $lucky,
      ...(
        Balls::classicBallsColumn()
          |> (static fn (array $columns): array => array_slice($columns, 0, count($balls)))
          |> (static fn (array $columns): array => array_combine($columns, $balls))
      ),
    ];

    $transaction = $this->databaseConnection->startTransaction();

    try {
      $this->databaseConnection
        ->delete(Prediction::LOTTO_PREDICT_TABLE)
        ->condition('draw_id', $draw_id)
        ->execute();

      $this->databaseConnection
        ->insert(Prediction::LOTTO_PREDICT_TABLE)
        ->fields($fields)
        ->execute();
    }
    catch (\Throwable $exception) {
      $transaction->rollBack();

      // Any failure (the core may rethrow a non database exception) is
      // normalized: callers only handle database exceptions.
      throw new DatabaseExceptionWrapper('Unable to save the prediction: ' . $exception->getMessage(), 0, $exception);
    }

    $transaction->commitOrRelease();
    $this->cacheTagsInvalidator->invalidateTags(self::CACHE_TAGS);
  }

  /**
   * Encodes the weights of the ranking criteria in JSON.
   *
   * @param array<string, array<string, float>>|null $weights
   *   The weights by drum then criterion.
   *
   * @return string|null
   *   The JSON, NULL without weights.
   *
   * @throws \JsonException
   */
  private function encodeWeights(?array $weights): ?string {
    // Validated finite numbers: the encoding cannot fail. "0.0" kept as is.
    $json = $weights === NULL
      ? FALSE
      : json_encode($weights, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);

    return is_string($json)
      ? $json
      : NULL;
  }

}
