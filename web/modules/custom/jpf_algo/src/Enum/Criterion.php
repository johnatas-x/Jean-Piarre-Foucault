<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Enum;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Ranking criteria weighted by the prediction engines (keys of the weights).
 */
enum Criterion: string {

  case Day = 'day';
  case Recent = 'recent';
  case Delay = 'delay';
  case Friends = 'friends';
  case Percentage = 'percentage';

  /**
   * Gets the translatable label.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The label.
   */
  #[\NoDiscard]
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Day => new TranslatableMarkup('Best day'),
      self::Recent => new TranslatableMarkup('Recent outings'),
      self::Delay => new TranslatableMarkup('Delay'),
      self::Friends => new TranslatableMarkup('Friends'),
      self::Percentage => new TranslatableMarkup('Percentage'),
    };
  }

}
