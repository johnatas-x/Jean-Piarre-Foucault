<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_sender\Build;

use Drupal\Tests\jpf_utils\Build\JpfBuildTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Build tests for jpf_sender module YAML configuration.
 */
#[Group('Custom')]
#[TestDox('Sender: Build configuration')]
final class JpfSenderBuildTest extends JpfBuildTestBase {

  #[Test]
  #[TestDox('Info definition is correct')]
  public function infoDefinition(): void {
    $info = $this->parseYaml('jpf_sender.info.yml');

    $this->assertSame('JPF : Sender', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(['jpf_algo:jpf_algo'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition is correct')]
  public function servicesDefinition(): void {
    $services = $this->parseYaml('jpf_sender.services.yml');

    $this->assertCommonServices($services);
  }

}
