<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_home\Unit;

use Drupal\jpf_home\Controller\HomepageController;
use Drupal\jpf_home\Services\HomepageHelperInterface;
use Drupal\jpf_store\Services\DrawCalendarInterface;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(HomepageController::class)]
#[Group('Custom')]
#[TestDox('Home: HomepageController unit')]
final class HomepageControllerTest extends UnitTestCase {

  #[Test]
  #[TestDox('content() returns the homepage render array with draws data, last/next draw dates, library and cache metadata')]
  public function contentReturnsHomepageRenderArray(): void {
    $last_draw = ['balls' => [1, 2, 3, 4, 5], 'lucky' => 6];
    $last_predict = ['balls' => [7, 8, 9, 10, 11], 'lucky' => 2];
    $next_predict = ['balls' => [], 'lucky' => NULL];

    $helper = $this->createMock(HomepageHelperInterface::class);
    $helper->method('getLastData')->willReturnMap([
      ['draw', 'id', $last_draw],
      ['prediction', 'draw_id', $last_predict],
    ]);
    $helper->expects($this->once())->method('nextPrediction')->willReturn($next_predict);
    $calendar = $this->createMock(DrawCalendarInterface::class);
    $calendar->expects($this->once())->method('lastDrawTimestamp')->willReturn(1_797_375_600);
    $calendar->expects($this->once())->method('nextDrawTimestamp')->willReturn(1_797_634_800);

    $build = new HomepageController($helper, $calendar)->content();

    $this->assertSame([
      '#theme' => 'homepage',
      '#last_draw' => $last_draw,
      '#last_draw_date' => 1_797_375_600,
      '#last_predict' => $last_predict,
      '#next_predict' => $next_predict,
      '#next_draw_date' => 1_797_634_800,
      '#attached' => [
        'library' => [
          'jpf_home/jpf_home',
        ],
      ],
      '#cache' => [
        'tags' => [
          'homepage_data',
          SchemaInterface::LOTTO_DRAWS_CACHE_TAG,
        ],
        'max-age' => 3600,
      ],
    ], $build);
  }

}
