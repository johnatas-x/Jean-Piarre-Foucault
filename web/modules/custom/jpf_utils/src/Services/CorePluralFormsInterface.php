<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Services;

/**
 * Interface for the plural formulae of the translations of Drupal core.
 */
interface CorePluralFormsInterface {

  /**
   * Gets the plural formula of a language, from the translation of core.
   *
   * @param string $language_code
   *   The code of the language.
   *
   * @return string|null
   *   The plural formula, like 'nplurals=2; plural=(n>1);', or NULL when not
   *   found or invalid.
   */
  #[\NoDiscard]
  public function get(string $language_code): ?string;

  /**
   * Replaces the plural formula placeholder of potx in a .po file.
   *
   * @param string $content
   *   The content of the .po file.
   * @param string $language_code
   *   The code of the language.
   *
   * @return string
   *   The content, with the plural formula of the language, unchanged when not
   *   found.
   */
  #[\NoDiscard]
  public function fillHeader(string $content, string $language_code): string;

}
