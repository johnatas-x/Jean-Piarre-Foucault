<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_stats\Unit;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\jpf_stats\Hook\JpfStatsHooks;
use Drupal\jpf_stats\Services\FillStatsInterface;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(JpfStatsHooks::class)]
#[Group('Custom')]
#[TestDox('Stats: JpfStatsHooks unit')]
final class JpfStatsHooksTest extends UnitTestCase {

  #[Test]
  #[TestDox('jpfImportDataImported() fills stats of every ball of every type, then invalidates the stats cache tag')]
  public function jpfImportDataImportedFillsAllStatsAndInvalidatesTag(): void {
    $expected_calls = [];

    foreach (Balls::classicNumbers() as $ball) {
      $expected_calls[] = [Versions::Fifth, 'balls', $ball];
    }

    foreach (Balls::luckyNumbers() as $ball) {
      $expected_calls[] = [Versions::Fifth, 'lucky balls', $ball];
    }

    $calls = [];
    $fill_stats = $this->createMock(FillStatsInterface::class);
    $fill_stats->expects($this->exactly(count($expected_calls)))
      ->method('fillBallStats')
      ->willReturnCallback(static function (Versions $version, string $type, int $ball) use (&$calls): void {
        $calls[] = [$version, $type, $ball];
      });

    $invalidator = $this->createMock(CacheTagsInvalidatorInterface::class);
    $invalidator->expects($this->once())
      ->method('invalidateTags')
      ->with([SchemaInterface::LOTTO_STATS_CACHE_TAG]);
    $container = new ContainerBuilder();
    $container->set('cache_tags.invalidator', $invalidator);
    \Drupal::setContainer($container);

    new JpfStatsHooks($fill_stats)->jpfImportDataImported(Versions::Fifth);

    $this->assertSame($expected_calls, $calls);
  }

}
