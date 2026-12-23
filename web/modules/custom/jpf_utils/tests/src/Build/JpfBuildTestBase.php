<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Build;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Base class for all JPF module Build tests.
 */
#[CoversNothing]
abstract class JpfBuildTestBase extends TestCase {

  /**
   * The extension path.
   */
  protected string $extensionPath;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $reflection = new \ReflectionClass($this);
    $this->extensionPath = dirname((string) $reflection->getFileName(), 4);
  }

  /**
   * Returns the absolute path to a file from the extension.
   *
   * @param string $relative
   *   The relative path to the file.
   *
   * @return string
   *   The absolute path.
   */
  protected function getExtensionFile(string $relative): string {
    return $this->extensionPath . DIRECTORY_SEPARATOR . $relative;
  }

  /**
   * Asserts the info keys shared by all custom modules.
   *
   * @param array<mixed> $info
   *   The parsed info file.
   */
  protected function assertCommonModuleInfo(array $info): void {
    $module = basename($this->extensionPath);

    $this->assertSame('module', $info['type'] ?? NULL);
    $this->assertSame('^11.5 || ^12', $info['core_version_requirement'] ?? NULL);
    $this->assertSame('Custom', $info['package'] ?? NULL);
    $this->assertSame($module, $info['interface translation project'] ?? NULL);
    $this->assertSame(
      'extension://translations/%project.%language.po',
      $info['interface translation server pattern'] ?? NULL,
    );
    $this->assertFileExists($this->getExtensionFile("translations/$module.fr.po"));
  }

  /**
   * Asserts the services keys shared by all custom modules.
   *
   * @param array<mixed> $services
   *   The parsed services file.
   */
  protected function assertCommonServices(array $services): void {
    $module = basename($this->extensionPath);

    $this->assertSame([$module . '.skip_procedural_hook_scan' => TRUE], $services['parameters'] ?? NULL);

    if (array_key_exists('services', $services)) {
      $this->assertSame(['autoconfigure' => TRUE, 'autowire' => TRUE], $services['services']['_defaults'] ?? NULL);
    }
  }

  /**
   * Loads a YAML file and returns it as an array.
   *
   * @param string $relative
   *   The relative path to the YAML file.
   *
   * @return array<mixed>
   *   The parsed content.
   */
  protected function parseYaml(string $relative): array {
    $file = $this->getExtensionFile($relative);
    $this->assertFileExists($file, sprintf('The file %s exists.', $relative));
    $parsed = Yaml::parseFile($file);
    $this->assertIsArray($parsed, sprintf('The YAML file %s is correctly parsed into an array.', $relative));
    return $parsed ?? [];
  }

}
