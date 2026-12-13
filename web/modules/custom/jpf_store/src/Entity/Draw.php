<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Draw entity declaration.
 */
#[ContentEntityType(
  id: 'draw',
  label: new TranslatableMarkup('Draw'),
  label_singular: new TranslatableMarkup('draw'),
  label_plural: new TranslatableMarkup('draws'),
  entity_keys: [
    'id' => 'id',
  ],
  handlers: [
    'storage' => SqlContentEntityStorage::class,
  ],
  base_table: 'lotto_draws',
)]
class Draw extends BallEntityBase {}
