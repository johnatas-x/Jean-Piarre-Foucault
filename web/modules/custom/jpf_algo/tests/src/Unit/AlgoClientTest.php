<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Site\Settings;
use Drupal\jpf_algo\Exception\AlgoApiException;
use Drupal\jpf_algo\Services\AlgoClient;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_utils\Enum\Days;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use Psr\Http\Message\RequestInterface;

#[CoversClass(AlgoClient::class)]
#[Group('Custom')]
#[TestDox('Algo: AlgoClient unit')]
final class AlgoClientTest extends UnitTestCase {

  /**
   * Shared key (same as the Python tests).
   */
  private const string KEY = 'kkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk';

  /**
   * Current time.
   */
  private const int NOW = 1_800_000_000;

  /**
   * Signature of "POST /v5/prediction" at NOW, empty body.
   *
   * Same vector as python/jean-pyarre/tests/test_app.py.
   */
  private const string SIGNATURE_VECTOR = '781c5eedcd96a8edad54c26ed7dd38f1312e36cdee5675e29c8d119cce89b8e4';

  /**
   * Signature of "POST /v5/prediction" at NOW, next draw on Saturday.
   */
  private const string REQUEST_SIGNATURE = '98cd292919b00a220d68bee882197e3ad077f9e52eded93015bb1860812c4a3f';

  /**
   * Signature of "POST /v5/prediction" at NOW, unknown next draw day.
   */
  private const string REQUEST_SIGNATURE_NO_DAY = 'd1cd184c260222ee8b2d5df5d272d5d33e058774ccc678eb60ff44a0b3b8c806';

  /**
   * Requests sent through the mock handler.
   *
   * @var list<array{request: \Psr\Http\Message\RequestInterface, options: array<string, mixed>}>
   */
  private array $history = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    new Settings([
      AlgoClient::KEY_SETTING => self::KEY,
      AlgoClient::URL_SETTING => 'http://python:5000/',
    ]);
  }

  /**
   * Builds the client answering the given responses or exceptions.
   *
   * @param list<\Psr\Http\Message\ResponseInterface|\Throwable> $responses
   *   The queued responses.
   *
   * @return \Drupal\jpf_algo\Services\AlgoClient
   *   The client.
   */
  private function buildClient(array $responses): AlgoClient {
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($this->history));
    $time = $this->createStub(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn(self::NOW);

    return new AlgoClient(new Client(['handler' => $stack]), $time);
  }

  /**
   * Builds a response signed for the v5 request at NOW.
   *
   * @param string $body
   *   The body.
   * @param int $timestamp
   *   The response timestamp.
   * @param string|null $signed_body
   *   The signed body, the body when NULL.
   * @param string $request_signature
   *   The signature of the request.
   *
   * @return \GuzzleHttp\Psr7\Response
   *   The response.
   */
  private function signedResponse(
    string $body,
    int $timestamp = self::NOW,
    ?string $signed_body = NULL,
    string $request_signature = self::REQUEST_SIGNATURE,
  ): Response {
    return new Response(200, [
      AlgoClient::TIMESTAMP_HEADER => (string) $timestamp,
      AlgoClient::SIGNATURE_HEADER => AlgoClient::sign(
        self::KEY,
        AlgoClient::RESPONSE_METHOD,
        $request_signature,
        (string) $timestamp,
        $signed_body ?? $body,
      ),
    ], $body);
  }

  /**
   * Asserts predict() fails with the given message.
   *
   * @param \Drupal\jpf_algo\Services\AlgoClient $client
   *   The client.
   * @param string $message
   *   The expected message.
   */
  private function assertFailure(AlgoClient $client, string $message): void {
    $this->expectException(AlgoApiException::class);
    $this->expectExceptionMessage($message);

    (void) $client->predict(Versions::Fifth, Days::Saturday);
  }

  #[Test]
  #[TestDox('sign() matches the Python implementation')]
  public function signMatchesPython(): void {
    $this->assertSame(self::SIGNATURE_VECTOR, AlgoClient::sign(self::KEY, 'post', '/v5/prediction', (string) self::NOW, ''));
  }

  #[Test]
  #[TestDox('predict() sends a signed POST with the next draw day and returns the sorted prediction')]
  public function predictSendsSignedRequest(): void {
    $client = $this->buildClient([$this->signedResponse('{"version":"v5","balls":[41,3,33,12,25],"lucky":7}')]);

    $this->assertSame(
      ['balls' => [3, 12, 25, 33, 41], 'lucky' => 7, 'weights' => NULL],
      $client->predict(Versions::Fifth, Days::Saturday),
    );

    $this->assertCount(1, $this->history);
    $request = $this->history[0]['request'];
    $this->assertInstanceOf(RequestInterface::class, $request);
    $this->assertSame('POST', $request->getMethod());
    $this->assertSame('http://python:5000/v5/prediction', (string) $request->getUri());
    $this->assertSame((string) self::NOW, $request->getHeaderLine(AlgoClient::TIMESTAMP_HEADER));
    $this->assertSame(self::REQUEST_SIGNATURE, $request->getHeaderLine(AlgoClient::SIGNATURE_HEADER));
    $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
    $this->assertSame('{"draw_day":"Saturday"}', (string) $request->getBody());
    $this->assertFalse($this->history[0]['options']['allow_redirects']);
    $this->assertSame(2, $this->history[0]['options']['connect_timeout']);
  }

  #[Test]
  #[TestDox('predict() sends a NULL draw day when the next draw is unknown')]
  public function predictSendsNullDrawDay(): void {
    $body = '{"version":"v5","balls":[3,12,25,33,41],"lucky":7}';
    $response = $this->signedResponse($body, request_signature: self::REQUEST_SIGNATURE_NO_DAY);
    $client = $this->buildClient([$response]);

    $this->assertSame(['balls' => [3, 12, 25, 33, 41], 'lucky' => 7, 'weights' => NULL], $client->predict(Versions::Fifth, NULL));

    $request = $this->history[0]['request'];
    $this->assertInstanceOf(RequestInterface::class, $request);
    $this->assertSame('{"draw_day":null}', (string) $request->getBody());
    $this->assertSame(self::REQUEST_SIGNATURE_NO_DAY, $request->getHeaderLine(AlgoClient::SIGNATURE_HEADER));
  }

  /**
   * Invalid keys.
   *
   * @return array<string, array{mixed}>
   *   The keys.
   */
  public static function invalidKeyProvider(): array {
    return [
      'empty' => [''],
      'too short' => ['short'],
      'not a string' => [['k']],
    ];
  }

  /**
   * Tests predict() without a valid key.
   *
   * @param mixed $key
   *   The key setting.
   */
  #[Test]
  #[TestDox('predict() fails closed without a valid key, nothing sent')]
  #[DataProvider('invalidKeyProvider')]
  public function predictWithoutKeyFails(mixed $key): void {
    new Settings([AlgoClient::KEY_SETTING => $key]);
    $client = $this->buildClient([]);

    try {
      $this->assertFailure($client, 'Python API key missing or too short.');
    }
    finally {
      $this->assertSame([], $this->history);
    }
  }

  #[Test]
  #[TestDox('predict() fails when the API is unreachable')]
  public function predictUnreachableFails(): void {
    $client = $this->buildClient([new ConnectException('Refused', new Request('POST', '/'))]);

    $this->assertFailure($client, 'Python API unreachable.');
  }

  #[Test]
  #[TestDox('predict() fails on an HTTP error')]
  public function predictHttpErrorFails(): void {
    $client = $this->buildClient([new Response(401, [], '{"error":"Unauthorized"}')]);

    $this->assertFailure($client, 'Python API error (HTTP 401).');
  }

  /**
   * Badly signed responses.
   *
   * @return array<string, array{\Closure(self): \GuzzleHttp\Psr7\Response}>
   *   Response builders.
   */
  public static function badSignatureProvider(): array {
    $body = '{"version":"v5","balls":[3,12,25,33,41],"lucky":7}';

    return [
      'unsigned' => [static fn (self $test): Response => new Response(200, [], $body)],
      'tampered body' => [static fn (self $test): Response => $test->signedResponse($body, signed_body: '{}')],
      'stale' => [static fn (self $test): Response => $test->signedResponse($body, self::NOW - 31)],
      'future' => [static fn (self $test): Response => $test->signedResponse($body, self::NOW + 31)],
    ];
  }

  /**
   * Tests predict() with a badly signed response.
   *
   * @param \Closure(self): \GuzzleHttp\Psr7\Response $response
   *   The response builder.
   */
  #[Test]
  #[TestDox('predict() rejects unsigned, tampered or stale responses')]
  #[DataProvider('badSignatureProvider')]
  public function predictBadSignatureFails(\Closure $response): void {
    $this->assertFailure($this->buildClient([$response($this)]), 'Invalid Python API response signature.');
  }

  /**
   * Invalid predictions.
   *
   * @return array<string, array{string, string}>
   *   The body and the expected message.
   */
  public static function invalidPredictionProvider(): array {
    return [
      'not JSON' => ['<html>', 'Invalid Python API JSON.'],
      'too deep' => ['{"version":"v5","balls":[[[1]]]}', 'Invalid Python API JSON.'],
      'not an object' => ['[1,2]', 'Invalid Python API prediction version.'],
      'other version' => ['{"version":"v4","balls":[3,12,25,33,41],"lucky":7}', 'Invalid Python API prediction version.'],
      'missing balls' => ['{"version":"v5","lucky":7}', 'Invalid Python API prediction.'],
      'too few balls' => ['{"version":"v5","balls":[3,12,25,33],"lucky":7}', 'Invalid Python API prediction.'],
      'duplicate balls' => ['{"version":"v5","balls":[3,3,25,33,41],"lucky":7}', 'Invalid Python API prediction.'],
      'out of range ball' => ['{"version":"v5","balls":[0,12,25,33,41],"lucky":7}', 'Invalid Python API prediction.'],
      'string ball' => ['{"version":"v5","balls":["3",12,25,33,41],"lucky":7}', 'Invalid Python API prediction.'],
      'balls object' => ['{"version":"v5","balls":{"a":3,"b":12,"c":25,"d":33,"e":41},"lucky":7}', 'Invalid Python API prediction.'],
      'out of range lucky' => ['{"version":"v5","balls":[3,12,25,33,41],"lucky":11}', 'Invalid Python API prediction.'],
      'missing lucky' => ['{"version":"v5","balls":[3,12,25,33,41]}', 'Invalid Python API prediction.'],
    ];
  }

  /**
   * Tests predict() with an invalid (but signed) prediction.
   *
   * @param string $body
   *   The body.
   * @param string $message
   *   The expected message.
   */
  #[Test]
  #[TestDox('predict() strictly validates the prediction')]
  #[DataProvider('invalidPredictionProvider')]
  public function predictInvalidPredictionFails(string $body, string $message): void {
    $this->assertFailure($this->buildClient([$this->signedResponse($body)]), $message);
  }

  #[Test]
  #[TestDox('predict() returns the weights of the criteria by drum (sum 1 or all 0, missing criteria allowed)')]
  public function predictReturnsWeights(): void {
    $weights = '{"balls":{"day":0.25,"delay":0.75,"friends":0,"percentage":0.0,"recent":0},"lucky":{"day":0,"recent":0}}';
    $client = $this->buildClient([$this->signedResponse('{"version":"v5","balls":[3,12,25,33,41],"lucky":7,"weights":' . $weights . '}')]);

    $this->assertSame([
      'balls' => ['day' => 0.25, 'delay' => 0.75, 'friends' => 0.0, 'percentage' => 0.0, 'recent' => 0.0],
      'lucky' => ['day' => 0.0, 'recent' => 0.0],
    ], $client->predict(Versions::Fifth, Days::Saturday)['weights']);
  }

  /**
   * Invalid weights.
   *
   * @return array<string, array{string}>
   *   The JSON weights.
   */
  public static function invalidWeightsProvider(): array {
    return [
      'not an object' => ['[0.5,0.5]'],
      'missing drum' => ['{"balls":{"day":1}}'],
      'unknown drum' => ['{"balls":{"day":1},"lucky":{"day":1},"bonus":{"day":1}}'],
      'empty drum' => ['{"balls":{"day":1},"lucky":{}}'],
      'unknown criterion' => ['{"balls":{"day":0.5,"luck":0.5},"lucky":{"day":1}}'],
      'string weight' => ['{"balls":{"day":"1"},"lucky":{"day":1}}'],
      'null weight' => ['{"balls":{"day":1,"delay":null},"lucky":{"day":1}}'],
      'negative weight' => ['{"balls":{"day":1.5,"delay":-0.5},"lucky":{"day":1}}'],
      'not normalized' => ['{"balls":{"day":0.5,"delay":0.4},"lucky":{"day":1}}'],
    ];
  }

  /**
   * Tests predict() with invalid (but signed) weights.
   *
   * @param string $weights
   *   The JSON weights.
   */
  #[Test]
  #[TestDox('predict() strictly validates the weights')]
  #[DataProvider('invalidWeightsProvider')]
  public function predictInvalidWeightsFails(string $weights): void {
    $body = '{"version":"v5","balls":[3,12,25,33,41],"lucky":7,"weights":' . $weights . '}';

    $this->assertFailure($this->buildClient([$this->signedResponse($body)]), 'Invalid Python API weights.');
  }

}
