<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_views\Unit;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\jpf_views\Plugin\views\field\CustomLastDate;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversClass(CustomLastDate::class)]
#[Group('Custom')]
#[TestDox('Views: CustomLastDate field unit')]
final class CustomLastDateTest extends UnitTestCase {

  use ViewsFieldTestTrait;

  private DateFormatterInterface&MockObject $dateFormatter;
  private CustomLastDate $field;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->setUpTranslationContainer();
    $this->dateFormatter = $this->createMock(DateFormatterInterface::class);
    $field = $this->bindToTable(new CustomLastDate([], 'custom_last_date', [], $this->dateFormatter));
    $this->assertInstanceOf(CustomLastDate::class, $field);
    $this->field = $field;
  }

  #[Test]
  #[TestDox('render() formats the last date with the custom_short_day format')]
  public function renderFormatsLastDate(): void {
    $this->dateFormatter->expects($this->once())
      ->method('format')
      ->with(
        $this->callback(static fn (int $timestamp): bool => date('Y/m/d', $timestamp) === '2023/11/04'),
        'custom_short_day',
      )
      ->willReturn('Sat 04/11/2023');

    $this->assertSame('Sat 04/11/2023', $this->field->render($this->buildRow(['last' => '2023/11/04'])));
  }

  #[Test]
  #[TestDox('render() returns Unknown when the last date is NULL or invalid')]
  public function renderReturnsUnknownWhenLastIsNull(): void {
    $this->dateFormatter->expects($this->never())->method('format');

    $this->assertSame('Unknown', $this->field->render($this->buildRow(['last' => NULL])));
    $this->assertSame('Unknown', $this->field->render($this->buildRow(['last' => 'corrupted'])));
    $this->assertSame('Unknown', $this->field->render($this->buildRow(['last' => '2023/02/30'])));
  }

}
