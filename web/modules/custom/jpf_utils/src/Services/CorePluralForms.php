<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Services;

use Drupal\Component\Gettext\PoHeader;
use Drupal\Core\File\FileSystemInterface;

/**
 * Plural formulae of the downloaded translations of Drupal core.
 *
 * Core only keeps the parsed plural formulae, and potx only gets their strings
 * from the l10n_pconfig module: the header of the downloaded translation of
 * Drupal core has the plural formula of localize.drupal.org.
 */
class CorePluralForms implements CorePluralFormsInterface {

  /**
   * The directory of the downloaded translations.
   */
  private const string TRANSLATIONS_DIRECTORY = 'translations://';

  /**
   * The number of bytes read at the beginning of a file, enough for a header.
   */
  private const int HEADER_LENGTH = 4_096;

  /**
   * The placeholder of the plural formula in the header of potx.
   */
  private const string PLACEHOLDER = 'nplurals=INTEGER; plural=EXPRESSION;';

  /**
   * The plural formulae, NULL when not found, keyed by language code.
   *
   * @var array<string, string|null>
   */
  private array $pluralForms = [];

  /**
   * The CorePluralForms constructor.
   *
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system.
   */
  public function __construct(
    private readonly FileSystemInterface $fileSystem,
  ) {}

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function get(string $language_code): ?string {
    if (!array_key_exists($language_code, $this->pluralForms)) {
      $this->pluralForms[$language_code] = $this->read($language_code);
    }

    return $this->pluralForms[$language_code];
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function fillHeader(string $content, string $language_code): string {
    return str_replace(self::PLACEHOLDER, $this->get($language_code) ?? self::PLACEHOLDER, $content);
  }

  /**
   * Reads the plural formula of a language in the translation of core.
   *
   * @param string $language_code
   *   The code of the language.
   *
   * @return string|null
   *   The plural formula, or NULL when not found or invalid.
   */
  private function read(string $language_code): ?string {
    try {
      $uri = $this->fileSystem->scanDirectory(
        self::TRANSLATIONS_DIRECTORY,
        '/^drupal-.+\.' . preg_quote($language_code, '/') . '\.po$/',
      )
        |> array_key_first(...);
      $header = $uri === NULL
        ? ''
        : (string) file_get_contents((string) $uri, length: self::HEADER_LENGTH);
      // Header line: "Plural-Forms: nplurals=2; plural=(n>1);\n".
      preg_match('/^"Plural-Forms: (.+)\\\\n"$/m', $header, $matches);
      $plural_forms = $matches[1] ?? NULL;

      return $plural_forms !== NULL && new PoHeader()->parsePluralForms($plural_forms) !== FALSE
        ? $plural_forms
        : NULL;
    }
    catch (\Throwable) {
      // No translations directory (NotRegularDirectoryException) or an invalid
      // plural formula (\Exception of PoHeader::parsePluralForms()).
      return NULL;
    }
  }

}
