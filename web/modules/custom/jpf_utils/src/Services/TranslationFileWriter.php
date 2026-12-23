<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Services;

use Drupal\Core\File\Exception\FileException;
use Drupal\Core\File\FileSystemInterface;
use Drupal\potx\Extraction\Catalog;
use Drupal\potx\Potx;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Writes the translation files of the projects, with the plural formula.
 */
final readonly class TranslationFileWriter implements TranslationFileWriterInterface {

  /**
   * The TranslationFileWriter constructor.
   *
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system.
   * @param \Drupal\potx\Potx $potx
   *   The translation template extractor.
   * @param \Drupal\jpf_utils\Services\CorePluralFormsInterface $corePluralForms
   *   The plural formulae of the translations of Drupal core.
   */
  public function __construct(
    private FileSystemInterface $fileSystem,
    private Potx $potx,
    #[Autowire(service: CorePluralForms::class)]
    private CorePluralFormsInterface $corePluralForms,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function write(?Catalog $catalog, string $project_name, string $project_path, string $language_code): ?string {
    if ($catalog === NULL) {
      return NULL;
    }

    // The name is the title in the header of the file, so use the file name.
    $name = $project_name . '.' . $language_code;
    $template = $this->potx->buildTemplate($catalog, $name, $language_code, $language_code);

    if ($template === NULL) {
      return NULL;
    }

    $directory = $project_path . '/translations';
    $file = $directory . '/' . $name . '.po';
    $prepared = $this->fileSystem->prepareDirectory(
      $directory,
      FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS,
    );

    if ($prepared === FALSE) {
      throw new FileException(
        strtr('Cannot create translations directory for project %project.', ['%project' => $project_name]),
      );
    }

    // Potx only knows the plural formula with the l10n_pconfig module.
    $content = $this->corePluralForms->fillHeader($template->content(), $language_code);

    if (file_put_contents($file, $content) === FALSE) {
      throw new FileException(strtr('Failed to write translation file %file.', ['%file' => $file]));
    }

    return $file;
  }

}
