<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Services;

use Drupal\potx\Extraction\Catalog;

/**
 * Interface for the writer of the translation files of the projects.
 */
interface TranslationFileWriterInterface {

  /**
   * Writes the translatable strings of one project into one .po file.
   *
   * @param \Drupal\potx\Extraction\Catalog|null $catalog
   *   The catalog of the strings, or NULL when the project has no source files.
   * @param string $project_name
   *   The name of the project.
   * @param string $project_path
   *   The path of the project.
   * @param string $language_code
   *   The code of the language.
   *
   * @return string|null
   *   The path of the written translation file, or NULL when the project
   *   contains no translatable strings and nothing was written.
   *
   * @throws \Drupal\Core\File\Exception\FileException
   *   When the translation file cannot be written.
   */
  public function write(?Catalog $catalog, string $project_name, string $project_path, string $language_code): ?string;

}
