<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\jpf_store\Entity\BallEntityBase;

/**
 * Prediction entity declaration.
 */
#[ContentEntityType(
  id: 'prediction',
  label: new TranslatableMarkup('Prediction'),
  label_singular: new TranslatableMarkup('prediction'),
  label_plural: new TranslatableMarkup('predictions'),
  entity_keys: [
    'id' => 'id',
  ],
  handlers: [
    'storage' => SqlContentEntityStorage::class,
  ],
  base_table: 'lotto_prediction',
)]
class Prediction extends BallEntityBase {

  /**
   * The name of the table which contains all predictions.
   */
  public const string LOTTO_PREDICT_TABLE = 'lotto_prediction';

  /**
   * Gets the weights of the ranking criteria used by the engine.
   *
   * @return array<string, array<string, float>>|null
   *   The weights by drum ("balls", "lucky") then criterion, NULL if none
   *   (e.g. mock prediction).
   *
   * @throws \JsonException
   *   When the stored weights are not valid JSON.
   */
  #[\NoDiscard]
  public function weights(): ?array {
    $json = $this->get('weights')
      ->getString();

    // NULL column (no weights, e.g. mock prediction) = empty string.
    if ($json === '') {
      return NULL;
    }

    $drums = json_decode($json, TRUE, 512, JSON_THROW_ON_ERROR);

    if (!is_array($drums)) {
      return NULL;
    }

    $weights = [];

    foreach ($drums as $drum => $criteria) {
      $drum_weights = self::drumWeights($criteria);

      if (!is_string($drum) || $drum_weights === []) {
        continue;
      }

      $weights[$drum] = $drum_weights;
    }

    return $weights === []
      ? NULL
      : $weights;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['draw_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Draw ID'))
      ->setRequired(TRUE);

    $fields['weights'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Weights'))
      ->setDescription(new TranslatableMarkup('Weights of the ranking criteria (JSON).'))
      ->setRequired(FALSE);

    return $fields;
  }

  /**
   * Keeps the valid weights of a drum: numbers from 0 to 1 by criterion.
   *
   * @param mixed $criteria
   *   The decoded weights of the drum.
   *
   * @return array<string, float>
   *   The weights by criterion.
   */
  private static function drumWeights(mixed $criteria): array {
    if (!is_array($criteria)) {
      return [];
    }

    $weights = [];

    foreach ($criteria as $criterion => $weight) {
      if (!is_string($criterion) || (!is_int($weight) && !is_float($weight)) || $weight < 0 || $weight > 1) {
        continue;
      }

      $weights[$criterion] = (float) $weight;
    }

    return $weights;
  }

}
