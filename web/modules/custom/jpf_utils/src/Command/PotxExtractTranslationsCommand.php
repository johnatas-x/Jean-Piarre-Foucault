<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Command;

use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ExtensionList;
use Drupal\Core\File\Exception\FileException;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\jpf_utils\Services\CorePluralForms;
use Drupal\jpf_utils\Services\CorePluralFormsInterface;
use Drupal\jpf_utils\Services\TranslationFileWriter;
use Drupal\jpf_utils\Services\TranslationFileWriterInterface;
use Drupal\locale\LocaleLanguages;
use Drupal\potx\ApiVersion;
use Drupal\potx\Diagnostic\DiagnosticFormatter;
use Drupal\potx\Extraction\Catalog;
use Drupal\potx\Extraction\ExtractionOptions;
use Drupal\potx\Potx;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Extracts the translations of the projects into their own .po files.
 *
 * A plain Symfony Console command, found by vendor/bin/dr. Drush 13 runs it
 * through \Drupal\jpf_utils\Drush\Commands\PotxExtractTranslationsCommand.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 *
 * @mago-expect lint:kan-defect
 */
#[AsCommand(
  name: self::NAME,
  description: 'Extracts translations for Drupal projects using the potx module.',
  aliases: ['pet'],
)]
class PotxExtractTranslationsCommand extends Command {

  /**
   * The name of the command.
   */
  public const string NAME = 'potx:extract-translations';

  /**
   * The valid project types, NULL for all of them.
   */
  private const array VALID_PROJECT_TYPES = [NULL, 'module', 'theme', 'profile'];

  /**
   * The styles of the message blocks, keyed by type, as in SymfonyStyle.
   */
  private const array BLOCK_STYLES = ['ERROR' => 'fg=white;bg=red', 'WARNING' => 'fg=black;bg=yellow'];

  /**
   * The input/output style.
   */
  private SymfonyStyle $io;

  /**
   * The PotxExtractTranslationsCommand constructor.
   *
   * @param \Drupal\Core\Extension\ExtensionList $extensionListModule
   *   The module extension list.
   * @param \Drupal\Core\Extension\ExtensionList $extensionListTheme
   *   The theme extension list.
   * @param \Drupal\Core\Extension\ExtensionList $extensionListProfile
   *   The profile extension list.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   * @param \Drupal\potx\Potx $potx
   *   The translation template extractor.
   * @param \Drupal\locale\LocaleLanguages $localeLanguages
   *   The locale languages helper.
   * @param \Drupal\jpf_utils\Services\CorePluralFormsInterface $corePluralForms
   *   The plural formulae of the translations of Drupal core.
   * @param \Drupal\jpf_utils\Services\TranslationFileWriterInterface $poFileWriter
   *   The writer of the translation files.
   */
  public function __construct(
    #[Autowire(service: 'extension.list.module')]
    private readonly ExtensionList $extensionListModule,
    #[Autowire(service: 'extension.list.theme')]
    private readonly ExtensionList $extensionListTheme,
    #[Autowire(service: 'extension.list.profile')]
    private readonly ExtensionList $extensionListProfile,
    private readonly LanguageManagerInterface $languageManager,
    private readonly Potx $potx,
    private readonly LocaleLanguages $localeLanguages,
    #[Autowire(service: CorePluralForms::class)]
    private readonly CorePluralFormsInterface $corePluralForms,
    #[Autowire(service: TranslationFileWriter::class)]
    private readonly TranslationFileWriterInterface $poFileWriter,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addArgument(name: 'project', description: 'Module, theme or profile name.')
      ->addOption(
        name: 'type',
        mode: InputOption::VALUE_OPTIONAL,
        description: 'Drupal project type to target (module, theme, or profile). When omitted, all types are included.',
      )
      ->addOption(
        name: 'group',
        mode: InputOption::VALUE_OPTIONAL,
        description: 'Only projects whose path contains this directory name (e.g. custom, contrib) are included.',
        default: 'custom',
      )
      ->addOption(
        name: 'language',
        mode: InputOption::VALUE_OPTIONAL,
        description: 'Language code to extract (e.g. fr). When omitted, all enabled translatable languages are used.',
      )
      ->addUsage('potx:extract-translations jpf_store - Extracts translations for the project "jpf_store"')
      ->addUsage('potx:extract-translations --type=module - Extracts translations for all custom modules')
      ->addUsage('potx:extract-translations --language=fr - Extracts only French translations for all custom projects')
      ->addUsage('potx:extract-translations - Extracts translations for all custom projects');
  }

  /**
   * {@inheritdoc}
   */
  protected function initialize(InputInterface $input, OutputInterface $output): void {
    parent::initialize($input, $output);

    $this->io = new SymfonyStyle($input, $output);
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $type = $this->getStringValue($input->getOption('type'));

    if (!in_array($type, self::VALID_PROJECT_TYPES, TRUE)) {
      $this->display('ERROR', 'The project type should be omitted or one of module, theme or profile.');

      return self::FAILURE;
    }

    $language_codes = $this->getLanguageCodes($this->getStringValue($input->getOption('language')));

    if ($language_codes === []) {
      return self::FAILURE;
    }

    $projects = $this->getCustomProjects(
      $this->getStringValue($input->getArgument('project')),
      $type,
      $this->getStringValue($input->getOption('group')) ?? 'custom',
    );

    if ($projects === []) {
      return self::FAILURE;
    }

    try {
      $rows = $this->extractTranslations($projects, $language_codes);
    }
    catch (FileException $exception) {
      $this->io->newLine(2);
      $this->display('ERROR', $exception->getMessage());

      return self::FAILURE;
    }

    $this->report($rows);

    return self::SUCCESS;
  }

  /**
   * Gets the string value of an argument or an option.
   *
   * @param mixed $value
   *   The value of the argument or the option.
   *
   * @return string|null
   *   The value, or NULL when it is not a string.
   */
  private function getStringValue(mixed $value): ?string {
    return is_string($value)
      ? $value
      : NULL;
  }

  /**
   * Displays a message block.
   *
   * SymfonyStyle::error() and SymfonyStyle::warning() are not used, as potx
   * extracts their first argument as the literal message of a logger call.
   *
   * @param string $type
   *   The type of the block: ERROR or WARNING.
   * @param string $message
   *   The message.
   */
  private function display(string $type, string $message): void {
    $this->io->block($message, $type, self::BLOCK_STYLES[$type], ' ', TRUE);
  }

  /**
   * Extracts the translations of the projects into their .po files.
   *
   * @param array<string, string> $projects
   *   The paths of the projects, keyed by project name.
   * @param string[] $language_codes
   *   The codes of the languages.
   *
   * @return array<int, array{string, string, string|null}>
   *   The project name, the language code and the written file, or NULL when
   *   nothing was written, of each project and language.
   *
   * @throws \Drupal\Core\File\Exception\FileException
   *   When a translation file cannot be written.
   */
  private function extractTranslations(array $projects, array $language_codes): array {
    $this->io->title('Extracting translations.');
    $missing = array_filter($language_codes, fn (string $code): bool => $this->corePluralForms->get($code) === NULL);

    foreach ($missing as $code) {
      $this->display('WARNING', strtr('No plural formula found for language @code: fix the header manually.', [
        '@code' => $code,
      ]));
    }

    $this->io->progressStart(count($projects) * count($language_codes));
    $rows = [];

    foreach ($projects as $project_name => $project_path) {
      // The strings do not depend on the language, so extract them once.
      $catalog = $this->extractCatalog($project_name, $project_path);

      foreach ($language_codes as $language_code) {
        $file = $this->poFileWriter->write($catalog, $project_name, $project_path, $language_code);
        $rows[] = [$project_name, $language_code, $file];
        $this->io->progressAdvance();
      }
    }

    $this->io->progressFinish();

    return $rows;
  }

  /**
   * Reports the result of the extraction.
   *
   * @param array<int, array{string, string, string|null}> $rows
   *   The project name, the language code and the written file, or NULL when
   *   nothing was written, of each project and language.
   */
  private function report(array $rows): void {
    $skipped = count(array_filter($rows, static fn (array $row): bool => $row[2] === NULL));

    $this->io->table(
      ['Project', 'Language', 'File'],
      array_map(
        static fn (array $row): array => [$row[0], $row[1], $row[2] ?? 'Skipped, no translatable strings found.'],
        $rows,
      ),
    );

    if ($skipped > 0) {
      $this->display(
        'WARNING',
        strtr(
          'Skipped @count of @total project and language combinations, because no translatable strings were found.',
          ['@count' => (string) $skipped, '@total' => (string) count($rows)],
        ),
      );
    }

    if ($skipped === count($rows)) {
      $this->display('WARNING', 'No translation files were written.');

      return;
    }

    $this->io->success('Extraction of translations completed.');
  }

  /**
   * Extracts the translatable strings of one project.
   *
   * @param string $project_name
   *   The name of the project.
   * @param string $project_path
   *   The path of the project.
   *
   * @return \Drupal\potx\Extraction\Catalog|null
   *   The catalog of the strings, or NULL when the project has no source files.
   */
  private function extractCatalog(string $project_name, string $project_path): ?Catalog {
    // Runs share no state, so one run per project. The Drupal root is the
    // codebase of the config schema of the shipped configuration.
    $run = $this->potx->startRun(new ExtractionOptions(ApiVersion::Modern, DRUPAL_ROOT));
    // The submodules are projects of their own.
    $submodules = $project_name . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR;
    $files = array_filter(
      $run->sourceFiles($project_path . DIRECTORY_SEPARATOR),
      static fn (string $file): bool => !str_contains($file, $submodules),
    );

    if ($files === []) {
      return NULL;
    }

    foreach ($files as $file) {
      $run->extract($file, $file);
    }

    $result = $run->finish();

    foreach (array_map(new DiagnosticFormatter()->line(...), $result->diagnostics) as $diagnostic) {
      $this->display('WARNING', $diagnostic);
    }

    return $result->catalog;
  }

  /**
   * Gets the codes of the languages to extract.
   *
   * @param string|null $language_code
   *   The code of the language to extract, or NULL for all the languages.
   *
   * @return string[]
   *   The codes of the languages, or an empty array on error.
   */
  private function getLanguageCodes(?string $language_code): array {
    $language_codes = $this->languageManager->getLanguages()
      |> (fn (array $languages): array => array_filter($languages, $this->isValidTranslatableLanguage(...)))
      |> (static fn (array $languages): array => array_keys($languages));

    if ($language_code === NULL && $language_codes === []) {
      $this->display('ERROR', 'Failed to load any language that is suitable for translations.');
    }

    if ($language_code === NULL || $language_codes === []) {
      return $language_codes;
    }

    if (in_array($language_code, $language_codes, TRUE)) {
      return [$language_code];
    }

    $this->display('ERROR', strtr('Failed to load given language @code. Valid options are: @languageCodes.', [
      '@code' => $language_code,
      '@languageCodes' => implode(', ', $language_codes),
    ]));

    return [];
  }

  /**
   * Checks if a language is translatable.
   *
   * @param \Drupal\Core\Language\LanguageInterface $language
   *   The language.
   *
   * @return bool
   *   TRUE if the language is translatable, FALSE otherwise.
   */
  private function isValidTranslatableLanguage(LanguageInterface $language): bool {
    return !$language->isLocked() && $this->localeLanguages->isTranslatable($language->getId());
  }

  /**
   * Gets the enabled projects to extract.
   *
   * @param string|null $project_name
   *   The name of the project, or NULL for all the projects.
   * @param string|null $project_type
   *   The type of the projects, or NULL for all the types.
   * @param string $custom_group
   *   The directory name the path of the projects must contain.
   *
   * @return array<string, string>
   *   The paths of the projects, keyed by project name.
   */
  private function getCustomProjects(?string $project_name, ?string $project_type, string $custom_group): array {
    $projects = array_merge(
      $this->extensionListModule->getList(),
      $this->extensionListTheme->getList(),
      $this->extensionListProfile->getList(),
    );

    if ($project_name !== NULL && !isset($projects[$project_name])) {
      $this->display('ERROR', strtr('Project @project does not exist.', ['@project' => $project_name]));

      return [];
    }

    $list = [];

    foreach ($projects as $project) {
      if (!$this->isSelectedProject($project, $project_name, $project_type, $custom_group)) {
        continue;
      }

      $list[$project->getName()] = $project->getPath();
    }

    if ($list === []) {
      $this->display('ERROR', 'No enabled project matches the given name, type and group.');
    }

    return $list;
  }

  /**
   * Checks whether a project is enabled, of the given name, type and group.
   *
   * @param \Drupal\Core\Extension\Extension $project
   *   The project.
   * @param string|null $project_name
   *   The name of the project, or NULL for all the projects.
   * @param string|null $project_type
   *   The type of the projects, or NULL for all the types.
   * @param string $custom_group
   *   The directory name the path of the projects must contain.
   *
   * @return bool
   *   TRUE when the project is to extract.
   */
  private function isSelectedProject(
    Extension $project,
    ?string $project_name,
    ?string $project_type,
    string $custom_group,
  ): bool {
    $status = property_exists($project, 'status')
      ? $project->status
      : 1;

    $type_matches = ($project_type ?? $project->getType()) === $project->getType();
    $name_matches = ($project_name ?? $project->getName()) === $project->getName();
    $in_group = str_contains($project->getPath(), $custom_group . DIRECTORY_SEPARATOR);

    return $status === 1 && $type_matches && $name_matches && $in_group;
  }

}
