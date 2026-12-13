<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_views\Unit;

use Drupal\jpf_stats\Services\FillStatsInterface;
use Drupal\jpf_views\Plugin\views\field\CustomBestDay;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(CustomBestDay::class)]
#[Group('Custom')]
#[TestDox('Views: CustomBestDay field unit')]
final class CustomBestDayTest extends UnitTestCase {

  use ViewsFieldTestTrait;

  /**
   * Stored best_day values and their rendering.
   *
   * @return array<string, array{string|null, string}>
   *   The stored value and the expected output.
   */
  public static function renderProvider(): array {
    return [
      'null' => [NULL, ''],
      'single day' => ['Saturday', 'Saturday'],
      'tied days' => ['Monday' . FillStatsInterface::DAYS_SEPARATOR . 'Saturday', 'Monday or Saturday'],
      'unknown day kept as is' => ['Funday' . FillStatsInterface::DAYS_SEPARATOR . 'Wednesday', 'Funday or Wednesday'],
    ];
  }

  #[Test]
  #[TestDox('render() renders translated day labels joined with "or"')]
  #[DataProvider('renderProvider')]
  public function renderTranslatesDays(?string $best_day, string $expected): void {
    $this->setUpTranslationContainer();
    $field = $this->bindToTable(new CustomBestDay([], 'custom_best_day', []));

    $this->assertSame($expected, $field->render($this->buildRow(['best_day' => $best_day])));
  }

}
