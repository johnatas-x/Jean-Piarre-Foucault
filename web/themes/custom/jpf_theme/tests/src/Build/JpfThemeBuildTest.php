<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_theme\Build;

use Drupal\Tests\jpf_utils\Build\JpfBuildTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Build tests for jpf_theme YAML configuration and assets.
 */
#[Group('Custom')]
#[TestDox('Theme: Build configuration')]
final class JpfThemeBuildTest extends JpfBuildTestBase {

  /**
   * The SDC metadata JSON schema.
   */
  private const string SDC_SCHEMA = 'https://git.drupalcode.org/project/drupal/-/raw/HEAD/core/assets/schemas/v1/metadata.schema.json';

  #[Test]
  #[TestDox('Info definition is correct')]
  public function infoDefinition(): void {
    $info = $this->parseYaml('jpf_theme.info.yml');

    $this->assertSame('JPF: Theme', $info['name'] ?? NULL);
    $this->assertSame('theme', $info['type'] ?? NULL);
    $this->assertSame('^11.5 || ^12', $info['core_version_requirement'] ?? NULL);
    $this->assertSame('Custom', $info['package'] ?? NULL);
    $this->assertFalse($info['base theme'] ?? NULL);
    $this->assertTrue($info['enforce_prop_schemas'] ?? NULL);
    $this->assertArrayNotHasKey('dependencies', $info, 'The theme does not depend on modules.');
    $this->assertSame(['jpf_theme/global'], $info['libraries'] ?? NULL);
    $this->assertSame(['header', 'highlighted', 'content', 'footer'], array_keys($info['regions'] ?? []));
    $this->assertSame('jpf_theme', $info['interface translation project'] ?? NULL);
    $this->assertSame(
      'extension://translations/%project.%language.po',
      $info['interface translation server pattern'] ?? NULL,
    );
    $this->assertFileExists($this->getExtensionFile('translations/jpf_theme.fr.po'));
    $this->assertFileExists($this->getExtensionFile('logo.svg'));
    $this->assertFileExists($this->getExtensionFile('favicon.ico'));
    $this->assertFileExists($this->getExtensionFile('screenshot.png'), 'Shown on /admin/appearance.');
  }

  #[Test]
  #[TestDox('Libraries overrides and extensions target existing theme files')]
  public function librariesOverridesAndExtensions(): void {
    $info = $this->parseYaml('jpf_theme.info.yml');
    $libraries = $this->parseYaml('jpf_theme.libraries.yml');

    $this->assertFalse($info['libraries-override']['jpf_home/jpf_home'] ?? NULL);
    $replacement = $info['libraries-override']['jpf_views/jpf_views']['css']['theme']['assets/css/jpf_views.css'] ?? NULL;
    $this->assertSame('css/views-stats.css', $replacement);
    $this->assertFileExists($this->getExtensionFile($replacement));

    foreach ($info['libraries-extend'] ?? [] as $extensions) {
      foreach ($extensions as $extension) {
        $this->assertArrayHasKey(substr((string) $extension, strlen('jpf_theme/')), $libraries);
      }
    }

    // Merged into the Chart.js library: a dependency back to it would be a
    // cycle (CSS of the theme library dropped).
    $this->assertSame(['jpf_theme/charts'], $info['libraries-extend']['charts_chartjs/charts_chartjs'] ?? NULL);
    $this->assertArrayNotHasKey('dependencies', $libraries['charts'] ?? []);
  }

  #[Test]
  #[TestDox('Libraries definition is correct and files exist')]
  public function librariesDefinition(): void {
    $libraries = $this->parseYaml('jpf_theme.libraries.yml');

    $this->assertSame(['global', 'navigation', 'dialog', 'homepage', 'auth', 'algo', 'charts'], array_keys($libraries));

    foreach ($libraries as $name => $library) {
      // Libraries with JS have no version (cache busted on each cache rebuild).
      $expected_version = isset($library['js'])
        ? NULL
        : '1.x';
      $this->assertSame($expected_version, $library['version'] ?? NULL, sprintf('Library %s version.', $name));

      foreach ($library['css'] ?? [] as $files) {
        foreach (array_keys($files) as $file) {
          $this->assertFileExists($this->getExtensionFile((string) $file));
        }
      }

      foreach (array_keys($library['js'] ?? []) as $file) {
        $this->assertFileExists($this->getExtensionFile((string) $file));
      }
    }
  }

  #[Test]
  #[TestDox('Breakpoints are mobile-first')]
  public function breakpointsDefinition(): void {
    $breakpoints = $this->parseYaml('jpf_theme.breakpoints.yml');

    $this->assertSame(['jpf_theme.sm', 'jpf_theme.md', 'jpf_theme.lg', 'jpf_theme.xl'], array_keys($breakpoints));

    foreach ($breakpoints as $breakpoint) {
      $this->assertMatchesRegularExpression('/^all and \(width >= \d+rem\)$/', (string) $breakpoint['mediaQuery']);
    }
  }

  #[Test]
  #[TestDox('Icon pack sources exist')]
  public function iconsDefinition(): void {
    $icons = $this->parseYaml('jpf_theme.icons.yml');

    $this->assertSame('svg', $icons['jpf_theme']['extractor'] ?? NULL);
    $this->assertSame(['icons/*.svg'], $icons['jpf_theme']['config']['sources'] ?? NULL);
    $this->assertNotEmpty(glob($this->getExtensionFile('icons/*.svg')));
    $this->assertFileExists($this->getExtensionFile('icons/star.svg'));
  }

  #[Test]
  #[TestDox('Components have a strict schema, a template and a stylesheet')]
  public function componentsDefinition(): void {
    $definitions = glob($this->getExtensionFile('components/*/*/*.component.yml')) ?: [];
    $this->assertCount(16, $definitions);

    foreach ($definitions as $definition) {
      $relative = substr($definition, strlen($this->getExtensionFile('')));
      $component = $this->parseYaml($relative);
      $name = basename($definition, '.component.yml');
      $group = basename(dirname($definition, 2));

      $this->assertSame(self::SDC_SCHEMA, $component['$schema'] ?? NULL, $relative);
      $this->assertSame(ucfirst($group), $component['group'] ?? NULL, $relative);
      $this->assertSame('stable', $component['status'] ?? NULL, $relative);
      $this->assertSame('object', $component['props']['type'] ?? NULL, $relative);
      $this->assertFalse($component['props']['additionalProperties'] ?? NULL, $relative);
      $this->assertFileExists(dirname($definition) . "/$name.twig");
      $this->assertFileExists(dirname($definition) . "/$name.css");
    }
  }

}
