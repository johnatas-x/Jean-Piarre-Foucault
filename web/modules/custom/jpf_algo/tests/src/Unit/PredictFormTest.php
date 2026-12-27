<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Unit;

use Drupal\Core\Database\DatabaseException;
use Drupal\Core\Form\FormState;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Utility\Error;
use Drupal\jpf_algo\Exception\AlgoApiException;
use Drupal\jpf_algo\Form\PredictForm;
use Drupal\jpf_algo\Services\AlgoClientInterface;
use Drupal\jpf_algo\Services\PredictionSaverInterface;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\jpf_store\Services\DrawCalendarInterface;
use Drupal\jpf_utils\Enum\Days;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Log\LogLevel;

#[CoversClass(PredictForm::class)]
#[Group('Custom')]
#[TestDox('Algo: PredictForm unit')]
final class PredictFormTest extends UnitTestCase {

  // Stubs by default: a test replaces the ones it sets expectations on with
  // mocks, before the form is built.
  private AlgoClientInterface&Stub $algoClient;
  private PredictionSaverInterface&Stub $predictionSaver;
  private DatabaseInterface&Stub $jpfDatabase;
  private MessengerInterface&Stub $messenger;
  private LoggerChannelInterface&Stub $logger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->algoClient = $this->createStub(AlgoClientInterface::class);
    $this->predictionSaver = $this->createStub(PredictionSaverInterface::class);
    $this->jpfDatabase = $this->createStub(DatabaseInterface::class);
    $this->messenger = $this->createStub(MessengerInterface::class);
    $this->logger = $this->createStub(LoggerChannelInterface::class);
  }

  /**
   * Builds the form with the current test doubles.
   *
   * @return \Drupal\jpf_algo\Form\PredictForm
   *   The form.
   */
  private function form(): PredictForm {
    $logger_factory = $this->createStub(LoggerChannelFactoryInterface::class);
    $logger_factory->method('get')->willReturnMap([['jpf_algo', $this->logger]]);
    $draw_calendar = $this->createStub(DrawCalendarInterface::class);
    $draw_calendar->method('nextDrawDay')->willReturn(Days::Saturday);

    $form = new PredictForm($this->algoClient, $this->predictionSaver, $this->jpfDatabase, $draw_calendar);
    $form->setStringTranslation($this->getStringTranslationStub());
    $form->setMessenger($this->messenger);
    $form->setLoggerFactory($logger_factory);

    return $form;
  }

  /**
   * Submits the form for the given version.
   *
   * @param \Drupal\jpf_algo\Form\PredictForm $predict_form
   *   The form.
   * @param \Drupal\jpf_store\Enum\Versions|null $version
   *   The version.
   */
  private function submit(PredictForm $predict_form, ?Versions $version = Versions::Fifth): void {
    $form_state = new FormState();
    $form = $predict_form->buildForm([], $form_state, $version);
    $predict_form->submitForm($form, $form_state);
  }

  #[Test]
  #[TestDox('getFormId() returns jpf_algo_predict')]
  public function formId(): void {
    $this->assertSame('jpf_algo_predict', $this->form()->getFormId());
  }

  #[Test]
  #[TestDox('buildForm() shows the predict button only with a version')]
  public function buildFormButtonAccess(): void {
    $predict_form = $this->form();
    $form = $predict_form->buildForm([], new FormState(), Versions::Fifth);
    $this->assertSame('Predict next draw', (string) $form['actions']['submit']['#value']);
    $this->assertTrue($form['actions']['submit']['#access']);

    $this->assertFalse($predict_form->buildForm([], new FormState())['actions']['submit']['#access']);
  }

  #[Test]
  #[TestDox('submitForm() saves the engine prediction and its weights for the upcoming draw (next draw day sent)')]
  public function submitSavesPrediction(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(7707);
    $weights = ['balls' => ['delay' => 1.0], 'lucky' => ['day' => 1.0]];
    $algo_client = $this->createMock(AlgoClientInterface::class);
    $algo_client->expects($this->once())
      ->method('predict')
      ->with(Versions::Fifth, Days::Saturday)
      ->willReturn(['balls' => [3, 12, 25, 33, 41], 'lucky' => 7, 'weights' => $weights]);
    $this->algoClient = $algo_client;
    $prediction_saver = $this->createMock(PredictionSaverInterface::class);
    $prediction_saver->expects($this->once())
      ->method('save')
      ->with(Versions::Fifth, 7708, [3, 12, 25, 33, 41], 7, $weights);
    $this->predictionSaver = $prediction_saver;
    $messenger = $this->createMock(MessengerInterface::class);
    $messenger->expects($this->once())
      ->method('addStatus')
      ->with($this->callback(static fn (mixed $message): bool => (string) $message === 'Prediction saved for draw 7708.'));
    $messenger->expects($this->never())->method('addError');
    $this->messenger = $messenger;

    $this->submit($this->form());
  }

  #[Test]
  #[TestDox('submitForm() without any draw shows an error, engine not called')]
  public function submitWithoutDraw(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(NULL);
    $algo_client = $this->createMock(AlgoClientInterface::class);
    $algo_client->expects($this->never())->method('predict');
    $this->algoClient = $algo_client;
    $messenger = $this->createMock(MessengerInterface::class);
    $messenger->expects($this->once())
      ->method('addError')
      ->with($this->callback(static fn (mixed $message): bool => (string) $message === 'No draw in database.'));
    $this->messenger = $messenger;

    $this->submit($this->form());
  }

  /**
   * Tests submitForm() when the engine or the database fails.
   */
  #[Test]
  #[TestDox('submitForm() logs engine/database failures and shows a generic error')]
  public function submitFailureIsLogged(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(7707);
    $this->algoClient->method('predict')->willReturnOnConsecutiveCalls(
      $this->throwException(new AlgoApiException('Python API unreachable.')),
      ['balls' => [3, 12, 25, 33, 41], 'lucky' => 7, 'weights' => NULL],
    );
    // Any database exception (no wrapper: decoding it needs a connection).
    $database_exception = new class ('DB down') extends \RuntimeException implements DatabaseException {};
    $this->predictionSaver->method('save')->willThrowException($database_exception);
    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->exactly(2))
      ->method('log')
      ->with(LogLevel::ERROR, Error::DEFAULT_ERROR_MESSAGE, $this->anything());
    $this->logger = $logger;
    $messenger = $this->createMock(MessengerInterface::class);
    $messenger->expects($this->exactly(2))
      ->method('addError')
      ->with($this->callback(
        static fn (mixed $message): bool => (string) $message === 'The prediction engine is unavailable, please try again later.',
      ));
    $messenger->expects($this->never())->method('addStatus');
    $this->messenger = $messenger;

    $predict_form = $this->form();
    $this->submit($predict_form);
    $this->submit($predict_form);
  }

  #[Test]
  #[TestDox('submitForm() logs a database error while reading the last draw')]
  public function submitLastDrawErrorIsLogged(): void {
    $database_exception = new class ('DB down') extends \RuntimeException implements DatabaseException {};
    $this->jpfDatabase->method('getLastRecordId')->willThrowException($database_exception);
    $algo_client = $this->createMock(AlgoClientInterface::class);
    $algo_client->expects($this->never())->method('predict');
    $this->algoClient = $algo_client;
    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->once())->method('log');
    $this->logger = $logger;
    $messenger = $this->createMock(MessengerInterface::class);
    $messenger->expects($this->once())->method('addError');
    $this->messenger = $messenger;

    $this->submit($this->form());
  }

}
