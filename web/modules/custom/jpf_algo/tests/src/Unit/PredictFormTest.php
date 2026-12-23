<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Unit;

use Drupal\Core\Database\DatabaseException;
use Drupal\Core\Form\FormState;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Utility\Error;
use Drupal\jpf_algo\Exception\AlgoApiFailure;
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
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LogLevel;

#[CoversClass(PredictForm::class)]
#[Group('Custom')]
#[TestDox('Algo: PredictForm unit')]
final class PredictFormTest extends UnitTestCase {

  private AlgoClientInterface&MockObject $algoClient;
  private PredictionSaverInterface&MockObject $predictionSaver;
  private DatabaseInterface&MockObject $jpfDatabase;
  private MessengerInterface&MockObject $messenger;
  private LoggerChannelInterface&MockObject $logger;
  private PredictForm $form;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->algoClient = $this->createMock(AlgoClientInterface::class);
    $this->predictionSaver = $this->createMock(PredictionSaverInterface::class);
    $this->jpfDatabase = $this->createMock(DatabaseInterface::class);
    $this->messenger = $this->createMock(MessengerInterface::class);
    $this->logger = $this->createMock(LoggerChannelInterface::class);
    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->method('get')->with('jpf_algo')->willReturn($this->logger);

    $draw_calendar = $this->createMock(DrawCalendarInterface::class);
    $draw_calendar->method('nextDrawDay')->willReturn(Days::Saturday);

    $this->form = new PredictForm($this->algoClient, $this->predictionSaver, $this->jpfDatabase, $draw_calendar);
    $this->form->setStringTranslation($this->getStringTranslationStub());
    $this->form->setMessenger($this->messenger);
    $this->form->setLoggerFactory($logger_factory);
  }

  /**
   * Submits the form for the given version.
   *
   * @param \Drupal\jpf_store\Enum\Versions|null $version
   *   The version.
   */
  private function submit(?Versions $version = Versions::Fifth): void {
    $form_state = new FormState();
    $form = $this->form->buildForm([], $form_state, $version);
    $this->form->submitForm($form, $form_state);
  }

  #[Test]
  #[TestDox('getFormId() returns jpf_algo_predict')]
  public function formId(): void {
    $this->assertSame('jpf_algo_predict', $this->form->getFormId());
  }

  #[Test]
  #[TestDox('buildForm() shows the predict button only with a version')]
  public function buildFormButtonAccess(): void {
    $form = $this->form->buildForm([], new FormState(), Versions::Fifth);
    $this->assertSame('Predict next draw', (string) $form['actions']['submit']['#value']);
    $this->assertTrue($form['actions']['submit']['#access']);

    $this->assertFalse($this->form->buildForm([], new FormState())['actions']['submit']['#access']);
  }

  #[Test]
  #[TestDox('submitForm() saves the engine prediction for the upcoming draw (next draw day sent)')]
  public function submitSavesPrediction(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(7707);
    $this->algoClient->expects($this->once())
      ->method('predict')
      ->with(Versions::Fifth, Days::Saturday)
      ->willReturn(['balls' => [3, 12, 25, 33, 41], 'lucky' => 7]);
    $this->predictionSaver->expects($this->once())
      ->method('save')
      ->with(Versions::Fifth, 7708, [3, 12, 25, 33, 41], 7);
    $this->messenger->expects($this->once())
      ->method('addStatus')
      ->with($this->callback(static fn (mixed $message): bool => (string) $message === 'Prediction saved for draw 7708.'));
    $this->messenger->expects($this->never())->method('addError');

    $this->submit();
  }

  #[Test]
  #[TestDox('submitForm() without any draw shows an error, engine not called')]
  public function submitWithoutDraw(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(NULL);
    $this->algoClient->expects($this->never())->method('predict');
    $this->messenger->expects($this->once())
      ->method('addError')
      ->with($this->callback(static fn (mixed $message): bool => (string) $message === 'No draw in database.'));

    $this->submit();
  }

  /**
   * Tests submitForm() when the engine or the database fails.
   */
  #[Test]
  #[TestDox('submitForm() logs engine/database failures and shows a generic error')]
  public function submitFailureIsLogged(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(7707);
    $this->algoClient->method('predict')->willReturnOnConsecutiveCalls(
      $this->throwException(new AlgoApiFailure('Python API unreachable.')),
      ['balls' => [3, 12, 25, 33, 41], 'lucky' => 7],
    );
    // Any database exception (no wrapper: decoding it needs a connection).
    $database_exception = new class ('DB down') extends \RuntimeException implements DatabaseException {};
    $this->predictionSaver->method('save')->willThrowException($database_exception);
    $this->logger->expects($this->exactly(2))
      ->method('log')
      ->with(LogLevel::ERROR, Error::DEFAULT_ERROR_MESSAGE, $this->anything());
    $this->messenger->expects($this->exactly(2))
      ->method('addError')
      ->with($this->callback(
        static fn (mixed $message): bool => (string) $message === 'The prediction engine is unavailable, please try again later.',
      ));
    $this->messenger->expects($this->never())->method('addStatus');

    $this->submit();
    $this->submit();
  }

  #[Test]
  #[TestDox('submitForm() logs a database error while reading the last draw')]
  public function submitLastDrawErrorIsLogged(): void {
    $database_exception = new class ('DB down') extends \RuntimeException implements DatabaseException {};
    $this->jpfDatabase->method('getLastRecordId')->willThrowException($database_exception);
    $this->algoClient->expects($this->never())->method('predict');
    $this->logger->expects($this->once())->method('log');
    $this->messenger->expects($this->once())->method('addError');

    $this->submit();
  }

}
