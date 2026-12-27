<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Form;

use Drupal\Core\Database\DatabaseException;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Utility\Error;
use Drupal\jpf_algo\Exception\AlgoApiException;
use Drupal\jpf_algo\Services\AlgoClient;
use Drupal\jpf_algo\Services\AlgoClientInterface;
use Drupal\jpf_algo\Services\PredictionSaver;
use Drupal\jpf_algo\Services\PredictionSaverInterface;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\Database;
use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\jpf_store\Services\DrawCalendar;
use Drupal\jpf_store\Services\DrawCalendarInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Asks the Python engine for the next draw prediction, then saves it.
 *
 * Form API: CSRF token, POST only.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class PredictForm extends FormBase {

  /**
   * The PredictForm constructor.
   *
   * @param \Drupal\jpf_algo\Services\AlgoClientInterface $algoClient
   *   The Python API client.
   * @param \Drupal\jpf_algo\Services\PredictionSaverInterface $predictionSaver
   *   The prediction saver.
   * @param \Drupal\jpf_store\Services\DatabaseInterface $jpfDatabase
   *   JPF database service.
   * @param \Drupal\jpf_store\Services\DrawCalendarInterface $drawCalendar
   *   The draw calendar service.
   */
  public function __construct(
    #[Autowire(service: AlgoClient::class)]
    protected readonly AlgoClientInterface $algoClient,
    #[Autowire(service: PredictionSaver::class)]
    protected readonly PredictionSaverInterface $predictionSaver,
    #[Autowire(service: Database::class)]
    protected readonly DatabaseInterface $jpfDatabase,
    #[Autowire(service: DrawCalendar::class)]
    protected readonly DrawCalendarInterface $drawCalendar,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'jpf_algo_predict';
  }

  /**
   * {@inheritdoc}
   *
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param \Drupal\jpf_store\Enum\Versions|null $version
   *   The lottery version.
   *
   * @return array
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Versions $version = NULL): array {
    $form_state->set('version', $version);

    $form['actions'] = [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => $this->t('Predict next draw'),
        '#access' => $version instanceof Versions,
      ],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $version = $form_state->get('version');

    try {
      $last_draw_id = $this->jpfDatabase->getLastRecordId();

      if (!$version instanceof Versions || $last_draw_id === NULL) {
        $this->messenger()->addError($this->t('No draw in database.'));

        return;
      }

      // The prediction is linked to the upcoming draw ID (as mockpred).
      $draw_id = $last_draw_id + 1;
      $prediction = $this->algoClient->predict($version, $this->drawCalendar->nextDrawDay());
      $this->predictionSaver->save(
        $version,
        $draw_id,
        $prediction['balls'],
        $prediction['lucky'],
        $prediction['weights'],
      );
    }
    catch (AlgoApiException|DatabaseException $exception) {
      Error::logException($this->logger('jpf_algo'), $exception);
      $this->messenger()->addError($this->t('The prediction engine is unavailable, please try again later.'));

      return;
    }

    $this->messenger()->addStatus($this->t('Prediction saved for draw @draw_id.', ['@draw_id' => $draw_id]));
  }

}
