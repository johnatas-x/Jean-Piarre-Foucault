<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Utility\Error;
use Drupal\jpf_algo\Controller\AlgoController;
use Drupal\jpf_algo\Entity\Prediction;
use Drupal\jpf_algo\Form\PredictForm;
use Drupal\jpf_store\Enum\Versions;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Log\LogLevel;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(AlgoController::class)]
#[Group('Custom')]
#[TestDox('Algo: AlgoController unit')]
final class AlgoControllerTest extends UnitTestCase {

  // Stubs by default: a test replaces the ones it sets expectations on with
  // mocks, before the controller is built.
  private EntityTypeManagerInterface&Stub $entityTypeManager;
  private FormBuilderInterface&Stub $formBuilder;
  private EntityStorageInterface&Stub $storage;
  private LoggerChannelInterface&Stub $logger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $url_generator = $this->createStub(UrlGeneratorInterface::class);
    $url_generator->method('generateFromRoute')->willReturnCallback(
      static fn (string $route, array $parameters): string => '/algo/' . $parameters['version'],
    );
    $container = new ContainerBuilder();
    $container->set('url_generator', $url_generator);
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);

    $this->storage = $this->createStub(EntityStorageInterface::class);
    $this->entityTypeManager = $this->createStub(EntityTypeManagerInterface::class);
    $this->formBuilder = $this->createStub(FormBuilderInterface::class);
    $this->logger = $this->createStub(LoggerChannelInterface::class);
  }

  /**
   * Builds the controller.
   *
   * @return \Drupal\jpf_algo\Controller\AlgoController
   *   The controller.
   */
  private function controller(): AlgoController {
    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->method('get')->with('jpf_algo')->willReturn($this->logger);

    return new AlgoController($this->entityTypeManager, $this->formBuilder, $logger_factory);
  }

  /**
   * The current version (v5 today).
   *
   * @return \Drupal\jpf_store\Enum\Versions
   *   The version.
   */
  private function currentVersion(): Versions {
    $version = Versions::currentVersion();
    $this->assertInstanceOf(Versions::class, $version);

    return $version;
  }

  /**
   * Makes the storage return the given prediction IDs and entity.
   *
   * @param array<int, int> $ids
   *   The query result.
   * @param \Drupal\jpf_algo\Entity\Prediction|null $prediction
   *   The loaded entity.
   */
  private function mockPredictionQuery(array $ids, ?Prediction $prediction = NULL): void {
    $query = $this->createMock(QueryInterface::class);
    $query->method('accessCheck')->with(FALSE)->willReturnSelf();
    $query->method('condition')->with('version', $this->currentVersion()->value)->willReturnSelf();
    $query->method('sort')->with('id', 'DESC')->willReturnSelf();
    $query->method('range')->with(0, 1)->willReturnSelf();
    $query->method('execute')->willReturn($ids);
    $this->entityTypeManager->method('getStorage')->willReturnMap([['prediction', $this->storage]]);
    $this->storage->method('getQuery')->willReturn($query);
    $this->storage->method('load')->willReturn($prediction);
  }

  #[Test]
  #[TestDox('versions() lists every version, newest first, current one flagged')]
  public function versionsListsAllVersions(): void {
    $build = $this->controller()->versions();

    $this->assertSame('jpf_algo_versions', $build['#theme']);
    $this->assertSame(
      Versions::cases()
        |> (static fn (array $versions): array => array_map(static fn (Versions $version): string => $version->value, $versions))
        |> array_reverse(...),
      array_column($build['#versions'], 'version'),
    );
    $this->assertSame('/algo/v5', $build['#versions'][0]['url']);
    $current = array_filter($build['#versions'], static fn (array $item): bool => $item['current']);
    $this->assertSame([$this->currentVersion()->value], array_column($current, 'version'));
  }

  #[Test]
  #[TestDox('version() of the current version renders the last prediction and the predict form')]
  public function versionCurrentRendersPredictionAndForm(): void {
    $version = $this->currentVersion();
    $draw_id = $this->createStub(FieldItemListInterface::class);
    $draw_id->method('getString')->willReturn('7708');
    $prediction = $this->createMock(Prediction::class);
    $prediction->method('get')->with('draw_id')->willReturn($draw_id);
    $prediction->method('balls')->willReturn([3, 12, 25, 33, 41]);
    $prediction->method('lucky')->willReturn(7);
    $this->mockPredictionQuery([6 => 6], $prediction);
    $form_builder = $this->createMock(FormBuilderInterface::class);
    $form_builder->expects($this->once())
      ->method('getForm')
      ->with(PredictForm::class, $version)
      ->willReturn(['#form_id' => 'jpf_algo_predict']);
    $this->formBuilder = $form_builder;

    $build = $this->controller()->version($version->value);

    $this->assertSame([
      '#theme' => 'jpf_algo_version',
      '#version' => $version->value,
      '#end_date' => NULL,
      '#prediction' => ['draw_id' => 7708, 'balls' => [3, 12, 25, 33, 41], 'lucky' => 7, 'weights' => []],
      '#form' => ['#form_id' => 'jpf_algo_predict'],
      '#cache' => ['tags' => ['prediction_list']],
    ], $build);
  }

  #[Test]
  #[TestDox('version() renders the weights of the last prediction in percent, criteria in the engines order')]
  public function versionCurrentRendersWeights(): void {
    $draw_id = $this->createStub(FieldItemListInterface::class);
    $draw_id->method('getString')->willReturn('7708');
    $prediction = $this->createStub(Prediction::class);
    $prediction->method('get')->willReturn($draw_id);
    $prediction->method('weights')->willReturn([
      'lucky' => ['day' => 1.0],
      'balls' => ['delay' => 0.75, 'unknown' => 0.5, 'day' => 0.25],
    ]);
    $this->mockPredictionQuery([6 => 6], $prediction);

    $weights = $this->controller()->version($this->currentVersion()->value)['#prediction']['weights'];

    // Classic balls first, unknown criterion ignored.
    $this->assertSame([
      ['Balls', [['Best day', 25.0], ['Delay', 75.0]]],
      ['Lucky ball', [['Best day', 100.0]]],
    ], array_map(
      static fn (array $drum): array => [(string) $drum['title'], array_map(
        static fn (array $criterion): array => [(string) $criterion['label'], $criterion['value']],
        $drum['criteria'],
      )],
      $weights,
    ));
  }

  #[Test]
  #[TestDox('version() of the current version without prediction renders no prediction')]
  public function versionCurrentWithoutPrediction(): void {
    $this->mockPredictionQuery([]);

    $build = $this->controller()->version($this->currentVersion()->value);

    $this->assertNull($build['#prediction']);
  }

  #[Test]
  #[TestDox('version() of the current version logs an unavailable prediction storage, renders no prediction')]
  public function versionCurrentWithoutStorage(): void {
    $this->entityTypeManager->method('getStorage')->willThrowException(new PluginNotFoundException('prediction'));
    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->once())
      ->method('log')
      ->with(LogLevel::ERROR, Error::DEFAULT_ERROR_MESSAGE, $this->anything());
    $this->logger = $logger;

    $build = $this->controller()->version($this->currentVersion()->value);

    $this->assertNull($build['#prediction']);
  }

  #[Test]
  #[TestDox('version() of a closed version renders its end date, no form nor prediction')]
  public function versionClosedRendersEndDate(): void {
    $entity_type_manager = $this->createMock(EntityTypeManagerInterface::class);
    $entity_type_manager->expects($this->never())->method('getStorage');
    $this->entityTypeManager = $entity_type_manager;
    $form_builder = $this->createMock(FormBuilderInterface::class);
    $form_builder->expects($this->never())->method('getForm');
    $this->formBuilder = $form_builder;

    $build = $this->controller()->version(Versions::First->value);

    $this->assertSame('2008-10-04', date('Y-m-d', $build['#end_date']));
    $this->assertNull($build['#prediction']);
    $this->assertNull($build['#form']);
  }

  #[Test]
  #[TestDox('version() and title() of an unknown version throw a 404')]
  public function unknownVersionIsNotFound(): void {
    $controller = $this->controller();

    try {
      (void) $controller->title('v9');
      $this->fail('No 404 for title().');
    }
    catch (NotFoundHttpException) {
      $this->expectException(NotFoundHttpException::class);
      (void) $controller->version('v9');
    }
  }

  #[Test]
  #[TestDox('title() contains the version')]
  public function titleContainsVersion(): void {
    $title = $this->controller()->title('v3');

    $this->assertSame('Algorithm v3', (string) $title);
  }

}
