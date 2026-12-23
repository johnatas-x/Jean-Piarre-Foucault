<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Enum;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\jpf_utils\Traits\EnumToArrayTrait;

/**
 * Days mapping and methods.
 */
enum Days: string {

  use EnumToArrayTrait;

  case Monday = 'Monday';
  case Tuesday = 'Tuesday';
  case Wednesday = 'Wednesday';
  case Thursday = 'Thursday';
  case Friday = 'Friday';
  case Saturday = 'Saturday';
  case Sunday = 'Sunday';

  /**
   * Gets the day from the value given by one of its methods (e.g. a CSV day).
   *
   * @param string $method
   *   The method name.
   * @param string|null $value
   *   The method output value.
   *
   * @return self|null
   *   The enum case or NULL if no match found.
   */
  #[\NoDiscard]
  public static function fromMethod(string $method, ?string $value): ?self {
    if (is_string($value) && method_exists(self::class, $method)) {
      foreach (self::cases() as $case) {
        // @phpstan-ignore-next-line method.dynamicName
        if ($case->$method() === mb_trim($value)) {
          return $case;
        }
      }
    }

    return NULL;
  }

  /**
   * Gets the translatable label.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The label.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Monday => new TranslatableMarkup('Monday'),
      self::Tuesday => new TranslatableMarkup('Tuesday'),
      self::Wednesday => new TranslatableMarkup('Wednesday'),
      self::Thursday => new TranslatableMarkup('Thursday'),
      self::Friday => new TranslatableMarkup('Friday'),
      self::Saturday => new TranslatableMarkup('Saturday'),
      self::Sunday => new TranslatableMarkup('Sunday'),
    };
  }

  /**
   * Gets the French uppercase day code (CSV value of v1).
   *
   * @return string
   *   The uppercase day code.
   */
  public function uppercaseDayCode(): string {
    return strtoupper($this->dayCode());
  }

  /**
   * Gets the French uppercase label (CSV value since v2).
   *
   * @return string
   *   The uppercase French label.
   */
  public function uppercaseFrenchLabel(): string {
    return strtoupper($this->frenchLabel());
  }

  /**
   * Gets the French capitalized label (value of the draws table).
   *
   * @return string
   *   The capitalize French label.
   */
  public function capitalizeFrenchLabel(): string {
    return ucfirst($this->frenchLabel());
  }

  /**
   * Gets the French label.
   *
   * @return string
   *   The French label.
   */
  private function frenchLabel(): string {
    return match ($this) {
      self::Monday => 'lundi',
      self::Tuesday => 'mardi',
      self::Wednesday => 'mercredi',
      self::Thursday => 'jeudi',
      self::Friday => 'vendredi',
      self::Saturday => 'samedi',
      self::Sunday => 'dimanche',
    };
  }

  /**
   * Gets the French day code (the first two letters).
   *
   * @return string
   *   The day code.
   */
  private function dayCode(): string {
    return substr($this->frenchLabel(), 0, 2);
  }

}
