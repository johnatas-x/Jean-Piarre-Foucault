<?php

declare(strict_types=1);

namespace Drupal\jpf_home\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Routing\Attribute\Route;
use Drupal\jpf_home\Services\HomepageHelper;
use Drupal\jpf_home\Services\HomepageHelperInterface;
use Drupal\jpf_store\Services\DrawCalendar;
use Drupal\jpf_store\Services\DrawCalendarInterface;
use Drupal\jpf_store\Services\SchemaInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Controller of the site homepage.
 */
class HomepageController extends ControllerBase {

  /**
   * Cache max-age in seconds.
   */
  private const int MAX_AGE = 3_600;

  /**
   * The HomepageController constructor.
   *
   * @param \Drupal\jpf_home\Services\HomepageHelperInterface $homepageHelper
   *   The homepage helper service.
   * @param \Drupal\jpf_store\Services\DrawCalendarInterface $drawCalendar
   *   The draw calendar service.
   */
  public function __construct(
    #[Autowire(service: HomepageHelper::class)]
    private readonly HomepageHelperInterface $homepageHelper,
    #[Autowire(service: DrawCalendar::class)]
    private readonly DrawCalendarInterface $drawCalendar,
  ) {}

  /**
   * Builds the homepage content.
   *
   * @return array<string, mixed>
   *   The page content renderer array.
   */
  #[Route(
    path: '/homepage',
    name: 'jpf_home.homepage',
    requirements: ['_access' => 'TRUE'],
    title: 'Jean-Piarre Foucault',
  )]
  public function content(): array {
    return [
      '#theme' => 'homepage',
      '#last_draw' => $this->homepageHelper->getLastData('draw'),
      '#last_draw_date' => $this->drawCalendar->lastDrawTimestamp(),
      '#last_predict' => $this->homepageHelper->getLastData('prediction', 'draw_id'),
      '#next_predict' => $this->homepageHelper->nextPrediction(),
      '#next_draw_date' => $this->drawCalendar->nextDrawTimestamp(),
      '#attached' => [
        'library' => [
          'jpf_home/jpf_home',
        ],
      ],
      '#cache' => [
        // Predictions (PredictionSaver) and imported draws (Database).
        'tags' => [
          'homepage_data',
          SchemaInterface::LOTTO_DRAWS_CACHE_TAG,
        ],
        // Safety net (render cache only: the page cache ignores it).
        'max-age' => self::MAX_AGE,
      ],
    ];
  }

}
