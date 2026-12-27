<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Services;

use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_utils\Enum\Days;

/**
 * Client of the internal Python API (prediction engines).
 */
interface AlgoClientInterface {

  /**
   * Asks the engine of a version for the prediction of the next draw.
   *
   * Requests and responses are signed (HMAC-SHA256, shared key), the
   * response is strictly validated.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   * @param \Drupal\jpf_utils\Enum\Days|null $draw_day
   *   The week day of the next draw (sent to the engine), NULL if unknown.
   *
   * @return array{balls: list<int>, lucky: int, weights: array<string, array<string, float>>|null}
   *   The predicted classic balls (sorted) and lucky ball, the weights of the
   *   ranking criteria by drum then criterion (NULL if the engine sent none).
   *
   * @throws \Drupal\jpf_algo\Exception\AlgoApiException
   *   Missing key, unreachable API, invalid signature or invalid data.
   */
  public function predict(Versions $version, ?Days $draw_day): array;

}
