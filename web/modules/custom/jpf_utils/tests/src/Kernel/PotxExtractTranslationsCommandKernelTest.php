<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Kernel;

use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ExtensionList;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Language\Language;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\TestTools\Attribute\ShareEnvironment;
use Drupal\jpf_utils\Command\PotxExtractTranslationsCommand;
use Drupal\jpf_utils\Drush\Commands\PotxExtractTranslationsCommand as DrushPotxExtractTranslationsCommand;
use Drupal\jpf_utils\Services\CorePluralForms;
use Drupal\jpf_utils\Services\TranslationFileWriter;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\locale\LocaleLanguages;
use Drupal\potx\Potx;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(PotxExtractTranslationsCommand::class)]
#[CoversClass(DrushPotxExtractTranslationsCommand::class)]
#[CoversClass(CorePluralForms::class)]
#[CoversClass(TranslationFileWriter::class)]
#[Group('Custom')]
#[TestDox('Utils: PotxExtractTranslationsCommand kernel')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
final class PotxExtractTranslationsCommandKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'file',
    'language',
    'locale',
    'potx',
    'jpf_utils',
  ];

  /**
   * The directory of the fixture projects, relative to the Drupal root.
   */
  private string $fixturesDirectory;

  /**
   * {@inheritdoc}
   */
  protected function setUpEnvironment(): void {
    $this->installSchema('locale', ['locales_source', 'locales_target', 'locales_location', 'locale_file']);
    $this->installConfig(['language', 'locale']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // The extensions require a real directory, relative to the Drupal root.
    $this->fixturesDirectory = 'sites/simpletest/jpf_potx_' . $this->randomMachineName();
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->container->get('file_system')->deleteRecursive($this->root . '/' . $this->fixturesDirectory);

    parent::tearDown();
  }

  #[Test]
  #[TestDox('Is a command of dr, and the same command in Drush')]
  public function isCommandOfDrAndDrush(): void {
    // The commands that vendor/bin/dr runs.
    $loader = $this->container->get('console.command_loader');
    $this->assertTrue($loader->has('potx:extract-translations'));
    $this->assertTrue($loader->has('pet'));
    $command = $loader->get('pet');
    $this->assertInstanceOf(LazyCommand::class, $command);
    $this->assertSame(PotxExtractTranslationsCommand::class, $command->getCommand()::class);

    $attributes = array_map(
      static fn (string $class): array => (new \ReflectionClass($class))->getAttributes(AsCommand::class)[0]->getArguments(),
      [PotxExtractTranslationsCommand::class, DrushPotxExtractTranslationsCommand::class],
    );
    $this->assertSame([
      'name' => 'potx:extract-translations',
      'description' => 'Extracts translations for Drupal projects using the potx module.',
      'aliases' => ['pet'],
    ], $attributes[0]);
    $this->assertSame($attributes[0], $attributes[1]);
  }

  #[Test]
  #[TestDox('Writes the .po file of a project with the existing translations, without the submodules')]
  public function writesTranslationFile(): void {
    $module = $this->createProject('jpf_potx_test', [
      'src/Fixture.php' => "<?php\n\nt('Fixture string');\nt('Untranslated string');\n",
      'modules/jpf_potx_test_sub/src/Sub.php' => "<?php\n\nt('Submodule string');\n",
    ]);
    $storage = $this->container->get('locale.storage');
    $source = $storage->createString(['source' => 'Fixture string'])->save();
    $storage->createTranslation(['lid' => $source->lid, 'language' => 'fr', 'translation' => 'Chaîne de test'])->save();

    $tester = $this->executeCommand(['project' => 'jpf_potx_test'], [$module]);

    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertStringContainsString('Extraction of translations completed.', $this->getDisplay($tester));

    $file = $module->getPath() . '/translations/jpf_potx_test.fr.po';
    $this->assertFileExists($file);
    // English is not translatable, so no file is written for it.
    $this->assertFileDoesNotExist($module->getPath() . '/translations/jpf_potx_test.en.po');

    $content = (string) file_get_contents($file);
    $this->assertStringContainsString('French translation of Drupal (jpf_potx_test.fr)', $content);
    $this->assertStringContainsString("msgid \"Fixture string\"\nmsgstr \"Chaîne de test\"", $content);
    $this->assertStringContainsString("msgid \"Untranslated string\"\nmsgstr \"\"", $content);
    $this->assertStringNotContainsString('Submodule string', $content);
  }

  #[Test]
  #[TestDox('Writes the plural formula of the translation of Drupal core in the header')]
  public function writesPluralFormsOfCore(): void {
    $module = $this->createProject('jpf_potx_test', ['src/Fixture.php' => "<?php\n\nt('Fixture string');\n"]);
    $file_system = $this->container->get('file_system');
    $directory = 'translations://';
    $file_system->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    $core_file = $directory . 'drupal-11.0.0.fr.po';
    file_put_contents($core_file, "msgid \"\"\nmsgstr \"\"\n\"Plural-Forms: nplurals=2; plural=(n>1);\\n\"\n");

    $tester = $this->executeCommand([], [$module]);
    // Not shared with the other methods.
    $file_system->delete($core_file);

    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertStringNotContainsString('No plural formula found', $this->getDisplay($tester));
    $this->assertStringContainsString(
      '"Plural-Forms: nplurals=2; plural=(n>1);\\n"',
      (string) file_get_contents($module->getPath() . '/translations/jpf_potx_test.fr.po'),
    );
  }

  #[Test]
  #[TestDox('Keeps the plural formula placeholder without translation of Drupal core')]
  public function keepsPluralFormsPlaceholder(): void {
    $module = $this->createProject('jpf_potx_test', ['src/Fixture.php' => "<?php\n\nt('Fixture string');\n"]);

    $tester = $this->executeCommand([], [$module]);

    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertStringContainsString(
      'No plural formula found for language fr: fix the header manually.',
      $this->getDisplay($tester),
    );
    $this->assertStringContainsString(
      '"Plural-Forms: nplurals=INTEGER; plural=EXPRESSION;\\n"',
      (string) file_get_contents($module->getPath() . '/translations/jpf_potx_test.fr.po'),
    );
  }

  #[Test]
  #[TestDox('Only extracts the enabled projects of the given type and group')]
  public function filtersProjects(): void {
    $enabled = $this->createProject('jpf_potx_enabled', ['enabled.php' => "<?php\n\nt('Enabled');\n"]);
    $disabled = $this->createProject('jpf_potx_disabled', ['disabled.php' => "<?php\n\nt('Disabled');\n"], status: 0);
    $contrib = $this->createProject('jpf_potx_contrib', ['contrib.php' => "<?php\n\nt('Contrib');\n"], 'contrib');
    $theme = $this->createProject('jpf_potx_theme', ['theme.php' => "<?php\n\nt('Theme');\n"], type: 'theme');

    $tester = $this->executeCommand(['--type' => 'module'], [$enabled, $disabled, $contrib], [$theme]);

    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertFileExists($enabled->getPath() . '/translations/jpf_potx_enabled.fr.po');
    $this->assertFileDoesNotExist($disabled->getPath() . '/translations/jpf_potx_disabled.fr.po');
    $this->assertFileDoesNotExist($contrib->getPath() . '/translations/jpf_potx_contrib.fr.po');
    $this->assertFileDoesNotExist($theme->getPath() . '/translations/jpf_potx_theme.fr.po');
  }

  #[Test]
  #[TestDox('Skips the projects without translatable strings')]
  public function skipsProjectsWithoutStrings(): void {
    $empty = $this->createProject('jpf_potx_empty', []);

    $tester = $this->executeCommand([], [$empty]);
    $display = $this->getDisplay($tester);

    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertStringContainsString('Skipped, no translatable strings found.', $display);
    $this->assertStringContainsString('Skipped 1 of 1 project and language combinations', $display);
    $this->assertStringContainsString('No translation files were written.', $display);
    $this->assertDirectoryDoesNotExist($empty->getPath() . '/translations');
  }

  #[Test]
  #[TestDox('Fails on an invalid project type')]
  public function failsOnInvalidType(): void {
    $tester = $this->executeCommand(['--type' => 'foo']);

    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertStringContainsString(
      'The project type should be omitted or one of module, theme or profile.',
      $this->getDisplay($tester),
    );
  }

  #[Test]
  #[TestDox('Fails on an invalid language')]
  public function failsOnInvalidLanguage(): void {
    $tester = $this->executeCommand(['--language' => 'xx']);

    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertStringContainsString(
      'Failed to load given language xx. Valid options are: fr.',
      $this->getDisplay($tester),
    );
  }

  #[Test]
  #[TestDox('Fails without a translatable language')]
  public function failsWithoutTranslatableLanguage(): void {
    // Only English, not translatable by default, without altering the shared
    // environment.
    $language_manager = $this->createStub(LanguageManagerInterface::class);
    $language_manager->method('getLanguages')->willReturn(['en' => new Language(['id' => 'en'])]);

    $tester = $this->executeCommand([], language_manager: $language_manager);

    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertStringContainsString(
      'Failed to load any language that is suitable for translations.',
      $this->getDisplay($tester),
    );
  }

  #[Test]
  #[TestDox('Fails on an unknown project')]
  public function failsOnUnknownProject(): void {
    $tester = $this->executeCommand(['project' => 'jpf_potx_unknown']);

    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertStringContainsString('Project jpf_potx_unknown does not exist.', $this->getDisplay($tester));
  }

  #[Test]
  #[TestDox('Fails when no enabled project matches')]
  public function failsWithoutMatchingProject(): void {
    $disabled = $this->createProject('jpf_potx_disabled', ['disabled.php' => "<?php\n\nt('Disabled');\n"], status: 0);

    $tester = $this->executeCommand(['project' => 'jpf_potx_disabled'], [$disabled]);

    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertStringContainsString(
      'No enabled project matches the given name, type and group.',
      $this->getDisplay($tester),
    );
    $this->assertFileDoesNotExist($disabled->getPath() . '/translations/jpf_potx_disabled.fr.po');
  }

  #[Test]
  #[TestDox('Fails when the translations directory cannot be created')]
  public function failsOnTranslationsDirectoryError(): void {
    // A file named as the translations directory prevents its creation.
    $module = $this->createProject('jpf_potx_test', [
      'src/Fixture.php' => "<?php\n\nt('Fixture string');\n",
      'translations' => '',
    ]);

    $tester = $this->executeCommand([], [$module]);

    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertStringContainsString(
      'Cannot create translations directory for project jpf_potx_test.',
      $this->getDisplay($tester),
    );
  }

  /**
   * Creates a fixture project.
   *
   * @param string $name
   *   The name of the project.
   * @param array<string, string> $files
   *   The contents of the files, keyed by path relative to the project.
   * @param string $group
   *   The directory of the project.
   * @param int $status
   *   The status of the project.
   * @param string $type
   *   The type of the project.
   *
   * @return \Drupal\Core\Extension\Extension
   *   The extension of the project.
   */
  private function createProject(
    string $name,
    array $files,
    string $group = 'custom',
    int $status = 1,
    string $type = 'module',
  ): Extension {
    $path = $this->fixturesDirectory . '/' . $group . '/' . $name;
    // An info file without translatable strings.
    $files[$name . '.info.yml'] = 'type: ' . $type . "\n";

    foreach ($files as $file => $content) {
      $file_path = $this->root . '/' . $path . '/' . $file;

      if (!is_dir(dirname($file_path))) {
        mkdir(dirname($file_path), 0777, TRUE);
      }

      file_put_contents($file_path, $content);
    }

    $extension = new Extension($this->root, $type, $path . '/' . $name . '.info.yml');
    $extension->status = $status;

    return $extension;
  }

  /**
   * Executes the command with the given projects.
   *
   * @param array<string, string> $input
   *   The arguments and the options of the command.
   * @param \Drupal\Core\Extension\Extension[] $modules
   *   The modules.
   * @param \Drupal\Core\Extension\Extension[] $themes
   *   The themes.
   * @param \Drupal\Core\Language\LanguageManagerInterface|null $language_manager
   *   The language manager, the container one if NULL.
   *
   * @return \Symfony\Component\Console\Tester\CommandTester
   *   The command tester, after the execution.
   */
  private function executeCommand(
    array $input,
    array $modules = [],
    array $themes = [],
    ?LanguageManagerInterface $language_manager = NULL,
  ): CommandTester {
    $command = new PotxExtractTranslationsCommand(
      $this->createExtensionList($modules),
      $this->createExtensionList($themes),
      $this->createExtensionList([]),
      $language_manager ?? $this->container->get('language_manager'),
      $this->container->get(Potx::class),
      $this->container->get(LocaleLanguages::class),
      $this->container->get(CorePluralForms::class),
      $this->container->get(TranslationFileWriter::class),
    );
    $tester = new CommandTester($command);
    $tester->execute($input);

    return $tester;
  }

  /**
   * Creates an extension list stub.
   *
   * @param \Drupal\Core\Extension\Extension[] $extensions
   *   The extensions of the list.
   *
   * @return \Drupal\Core\Extension\ExtensionList
   *   The extension list.
   */
  private function createExtensionList(array $extensions): ExtensionList {
    $list = [];

    foreach ($extensions as $extension) {
      $list[$extension->getName()] = $extension;
    }

    $extension_list = $this->createStub(ExtensionList::class);
    $extension_list->method('getList')->willReturn($list);

    return $extension_list;
  }

  /**
   * Gets the display of the command, without the line wrapping.
   *
   * @param \Symfony\Component\Console\Tester\CommandTester $tester
   *   The command tester.
   *
   * @return string
   *   The display, with the whitespaces collapsed.
   */
  private function getDisplay(CommandTester $tester): string {
    return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
  }

}
