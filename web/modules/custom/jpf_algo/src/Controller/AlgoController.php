<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Controller;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Routing\Attribute\Route;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;
use Drupal\jpf_algo\Entity\Prediction;
use Drupal\jpf_algo\Enum\Criterion;
use Drupal\jpf_algo\Form\PredictForm;
use Drupal\jpf_store\Enum\Versions;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Algorithm pages (the engines run in the internal Python API).
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class AlgoController implements ContainerInjectionInterface {

  use AutowireTrait;

  /**
   * Permission required by the algorithm pages.
   */
  public const string PERMISSION = 'administer site configuration';

  /**
   * Route of the versions list.
   */
  public const string VERSIONS_ROUTE = 'jpf_algo.versions';

  /**
   * Route of a version page.
   */
  public const string VERSION_ROUTE = 'jpf_algo.version';

  /**
   * The AlgoController constructor.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Form\FormBuilderInterface $formBuilder
   *   The form builder.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   The logger channel factory.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private FormBuilderInterface $formBuilder,
    private LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Builds the list of the lottery versions.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  #[Route(
    path: '/algo',
    name: self::VERSIONS_ROUTE,
    requirements: ['_permission' => self::PERMISSION],
    title: 'Algorithms',
  )]
  public function versions(): array {
    $current_version = Versions::currentVersion();
    $versions = Versions::cases()
      |> array_reverse(...)
      |> (static fn (array $cases): array => array_map(static fn (Versions $version): array => [
        'version' => $version->value,
        'url' => Url::fromRoute(self::VERSION_ROUTE, ['version' => $version->value])
          ->toString(),
        'current' => $version === $current_version,
      ], $cases));

    return [
      '#theme' => 'jpf_algo_versions',
      '#versions' => $versions,
    ];
  }

  /**
   * Builds the page of a version: closed, or last prediction and predict form.
   *
   * @param string $version
   *   The version (e.g. v5).
   *
   * @return array<string, mixed>
   *   The render array.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   Unknown version.
   */
  #[Route(
    path: '/algo/{version}',
    name: self::VERSION_ROUTE,
    requirements: ['_permission' => self::PERMISSION, 'version' => 'v\d+'],
    defaults: ['_title_callback' => self::class . '::title'],
  )]
  public function version(string $version): array {
    $lottery_version = $this->lotteryVersion($version);
    $is_current = $lottery_version === Versions::currentVersion();

    return [
      '#theme' => 'jpf_algo_version',
      '#version' => $lottery_version->value,
      '#end_date' => $is_current
        ? NULL
        : $this->endTimestamp($lottery_version),
      '#prediction' => $is_current
        ? $this->lastPrediction($lottery_version)
        : NULL,
      '#form' => $is_current
        ? $this->formBuilder->getForm(PredictForm::class, $lottery_version)
        : NULL,
      '#cache' => [
        'tags' => ['prediction_list'],
      ],
    ];
  }

  /**
   * Gets the title of a version page.
   *
   * @param string $version
   *   The version (e.g. v5).
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The title.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   Unknown version.
   */
  public function title(string $version): TranslatableMarkup {
    return new TranslatableMarkup('Algorithm @version', ['@version' => $this->lotteryVersion($version)->value]);
  }

  /**
   * Converts the route parameter, 404 if unknown.
   *
   * @param string $version
   *   The version (e.g. v5).
   *
   * @return \Drupal\jpf_store\Enum\Versions
   *   The lottery version.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   Unknown version.
   */
  private function lotteryVersion(string $version): Versions {
    return Versions::tryFrom($version) ?? throw new NotFoundHttpException();
  }

  /**
   * Gets the last day of a closed version.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return int|null
   *   The timestamp (midnight), NULL if unknown.
   */
  private function endTimestamp(Versions $version): ?int {
    // "!": midnight (the fields missing from the format are reset).
    $date = date_create_immutable_from_format('!Ymd', $version->end());

    return $date === FALSE
      ? NULL
      : $date->getTimestamp();
  }

  /**
   * Gets the last recorded prediction of a version.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return array{draw_id: int, balls: list<int|null>, lucky: int|null, weights: list<array<string, mixed>>}|null
   *   The prediction, NULL if none (or prediction storage unavailable).
   */
  private function lastPrediction(Versions $version): ?array {
    try {
      $storage = $this->entityTypeManager->getStorage('prediction');
    }
    catch (InvalidPluginDefinitionException|PluginNotFoundException $exception) {
      Error::logException($this->loggerFactory->get('jpf_algo'), $exception);

      return NULL;
    }

    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('version', $version->value)
      ->sort('id', 'DESC')
      ->range(0, 1)
      ->execute();
    $prediction = $ids === []
      ? NULL
      : $storage->load(array_first($ids));

    if (!$prediction instanceof Prediction) {
      return NULL;
    }

    return [
      'draw_id' => (int) $prediction->get('draw_id')->getString(),
      'balls' => $prediction->balls(),
      'lucky' => $prediction->lucky(),
      'weights' => $this->predictionWeights($prediction),
    ];
  }

  /**
   * Gets the displayed weights of the ranking criteria of a prediction.
   *
   * @param \Drupal\jpf_algo\Entity\Prediction $prediction
   *   The prediction.
   *
   * @return list<array{title: \Drupal\Core\StringTranslation\TranslatableMarkup, criteria: list<array<string, mixed>>}>
   *   The drums with weights, empty if none (or invalid stored JSON).
   */
  private function predictionWeights(Prediction $prediction): array {
    try {
      $weights = $prediction->weights() ?? [];
    }
    catch (\JsonException $exception) {
      Error::logException($this->loggerFactory->get('jpf_algo'), $exception);
      $weights = [];
    }

    return $this->displayedWeights($weights);
  }

  /**
   * Builds the weights of the ranking criteria for display, in percent.
   *
   * @param array<string, array<string, float>> $weights
   *   The weights by drum ("balls", "lucky") then criterion.
   *
   * @return list<array{title: \Drupal\Core\StringTranslation\TranslatableMarkup, criteria: list<array<string, mixed>>}>
   *   The drums with weights (classic balls first), their criteria in the
   *   order of priority of the engines (unknown ones ignored).
   */
  private function displayedWeights(array $weights): array {
    $drums = [
      'balls' => new TranslatableMarkup('Balls'),
      'lucky' => new TranslatableMarkup('Lucky ball'),
    ];
    $displayed = [];

    foreach ($drums as $drum => $title) {
      $criteria = [];

      foreach (Criterion::cases() as $criterion) {
        $weight = $weights[$drum][$criterion->value] ?? NULL;

        if ($weight === NULL) {
          continue;
        }

        $criteria[] = ['label' => $criterion->label(), 'value' => $weight * 100];
      }

      if ($criteria === []) {
        continue;
      }

      $displayed[] = ['title' => $title, 'criteria' => $criteria];
    }

    return $displayed;
  }

}
