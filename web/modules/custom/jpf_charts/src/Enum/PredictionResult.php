<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Enum;

/**
 * Result tier of a prediction compared to its draw.
 *
 * Same tiers as the homepage tags of jpf_theme.
 */
enum PredictionResult: string {

  case Loss = 'loss';
  case Refund = 'refund';
  case Win = 'win';
  case BigWin = 'big-win';

  /**
   * Minimum matching numbers of a win.
   */
  private const int WIN_MIN = 2;

  /**
   * Minimum matching numbers of a big win.
   */
  private const int BIG_WIN_MIN = 4;

  /**
   * Gets the tier of a result.
   *
   * @param int $matches
   *   The matching numbers count.
   * @param bool $lucky
   *   Whether the lucky ball matches.
   *
   * @return self
   *   The result tier.
   */
  #[\NoDiscard]
  public static function fromResult(int $matches, bool $lucky): self {
    return match (TRUE) {
      $matches >= self::BIG_WIN_MIN => self::BigWin,
      $matches >= self::WIN_MIN => self::Win,
      $lucky => self::Refund,
      default => self::Loss,
    };
  }

}
