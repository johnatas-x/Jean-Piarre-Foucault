<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Services;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Site\Settings;
use Drupal\jpf_algo\Exception\AlgoApiException;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_utils\Enum\Days;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Client of the internal Python API (python/jean-pyarre/app.py).
 *
 * Signature (same as python/jean-pyarre/auth.py): HMAC-SHA256 of
 * "METHOD\nPATH\nTIMESTAMP\nSHA256(BODY)". The response is bound to the
 * request: method RESPONSE, path = the request signature.
 */
final readonly class AlgoClient implements AlgoClientInterface {

  /**
   * Settings key of the API base URL (internal network only).
   */
  public const string URL_SETTING = 'jpf_algo_api_url';

  /**
   * Settings key of the shared HMAC key.
   */
  public const string KEY_SETTING = 'jpf_algo_api_key';

  /**
   * Default API base URL (DDEV python service).
   */
  public const string DEFAULT_URL = 'http://python:5000';

  /**
   * Timestamp header.
   */
  public const string TIMESTAMP_HEADER = 'X-Jpf-Timestamp';

  /**
   * Signature header.
   */
  public const string SIGNATURE_HEADER = 'X-Jpf-Signature';

  /**
   * Method used to sign the responses.
   */
  public const string RESPONSE_METHOD = 'RESPONSE';

  /**
   * Minimum length of the shared key.
   */
  public const int MIN_KEY_LENGTH = 32;

  /**
   * Maximum clock skew between Drupal and Python, in seconds.
   */
  public const int MAX_CLOCK_SKEW = 30;

  /**
   * Connection timeout, in seconds.
   */
  private const int CONNECT_TIMEOUT = 2;

  /**
   * Request timeout, in seconds (Gunicorn worker timeout + margin).
   */
  private const int TIMEOUT = 130;

  /**
   * The AlgoClient constructor.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    private ClientInterface $httpClient,
    private TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function predict(Versions $version, ?Days $draw_day): array {
    $key = $this->key();
    $path = '/' . $version->value . '/prediction';
    $timestamp = (string) $this->time->getCurrentTime();
    $request_body = $this->requestBody($draw_day);
    $signature = self::sign($key, 'POST', $path, $timestamp, $request_body);

    $response = $this->send($path, $timestamp, $signature, $request_body);
    $body = (string) $response->getBody();
    $this->verifyResponse($key, $signature, $response, $body);

    return $this->validate($version, $body);
  }

  /**
   * Signs a message.
   *
   * @param string $key
   *   The shared key.
   * @param string $method
   *   The HTTP method (or RESPONSE).
   * @param string $path
   *   The request path (or the request signature).
   * @param string $timestamp
   *   The UNIX timestamp.
   * @param string $body
   *   The body.
   *
   * @return string
   *   The hexadecimal signature.
   */
  public static function sign(string $key, string $method, string $path, string $timestamp, string $body): string {
    return [strtoupper($method), $path, $timestamp, hash('sha256', $body)]
      |> (static fn (array $parts): string => implode("\n", $parts))
      |> (static fn (string $payload): string => hash_hmac('sha256', $payload, $key));
  }

  /**
   * Gets the shared key, fails closed when missing or too short.
   *
   * @return string
   *   The key.
   *
   * @throws \Drupal\jpf_algo\Exception\AlgoApiException
   *   Missing or too short key.
   */
  private function key(): string {
    $key = Settings::get(self::KEY_SETTING, '');

    if (!is_string($key) || strlen($key) < self::MIN_KEY_LENGTH) {
      throw new AlgoApiException('Python API key missing or too short.');
    }

    return $key;
  }

  /**
   * Builds the request body: the week day of the next draw (NULL if unknown).
   *
   * @param \Drupal\jpf_utils\Enum\Days|null $draw_day
   *   The week day of the next draw.
   *
   * @return string
   *   The JSON body.
   *
   * @throws \Drupal\jpf_algo\Exception\AlgoApiException
   *   JSON encoding failure.
   */
  private function requestBody(?Days $draw_day): string {
    try {
      return json_encode(['draw_day' => $draw_day?->value], JSON_THROW_ON_ERROR);
    }
    catch (\JsonException $exception) {
      throw new AlgoApiException('Invalid Python API request.', previous: $exception);
    }
  }

  /**
   * Sends the signed request.
   *
   * @param string $path
   *   The request path.
   * @param string $timestamp
   *   The request timestamp.
   * @param string $signature
   *   The request signature.
   * @param string $body
   *   The JSON request body.
   *
   * @return \Psr\Http\Message\ResponseInterface
   *   The successful response.
   *
   * @throws \Drupal\jpf_algo\Exception\AlgoApiException
   *   Unreachable API or HTTP error.
   */
  private function send(string $path, string $timestamp, string $signature, string $body): ResponseInterface {
    $base_url = Settings::get(self::URL_SETTING, self::DEFAULT_URL);
    $base_url = is_string($base_url)
      ? $base_url
      : self::DEFAULT_URL;
    $url = rtrim($base_url, '/') . $path;

    try {
      $response = $this->httpClient->request('POST', $url, [
        RequestOptions::HEADERS => [
          'Accept' => 'application/json',
          'Content-Type' => 'application/json',
          self::TIMESTAMP_HEADER => $timestamp,
          self::SIGNATURE_HEADER => $signature,
        ],
        RequestOptions::BODY => $body,
        RequestOptions::CONNECT_TIMEOUT => self::CONNECT_TIMEOUT,
        RequestOptions::TIMEOUT => self::TIMEOUT,
        RequestOptions::ALLOW_REDIRECTS => FALSE,
        RequestOptions::HTTP_ERRORS => FALSE,
      ]);
    }
    catch (GuzzleException $exception) {
      throw new AlgoApiException('Python API unreachable.', previous: $exception);
    }

    if ($response->getStatusCode() !== Response::HTTP_OK) {
      throw new AlgoApiException(sprintf('Python API error (HTTP %d).', $response->getStatusCode()));
    }

    return $response;
  }

  /**
   * Checks the response signature (bound to the request) and its freshness.
   *
   * @param string $key
   *   The shared key.
   * @param string $request_signature
   *   The request signature.
   * @param \Psr\Http\Message\ResponseInterface $response
   *   The response.
   * @param string $body
   *   The response body.
   *
   * @throws \Drupal\jpf_algo\Exception\AlgoApiException
   *   Missing, invalid or stale signature.
   */
  private function verifyResponse(
    string $key,
    string $request_signature,
    ResponseInterface $response,
    string $body,
  ): void {
    $timestamp = $response->getHeaderLine(self::TIMESTAMP_HEADER);
    $is_fresh =
      ctype_digit($timestamp) && abs($this->time->getCurrentTime() - (int) $timestamp) <= self::MAX_CLOCK_SKEW;
    $expected = self::sign($key, self::RESPONSE_METHOD, $request_signature, $timestamp, $body);

    if (!$is_fresh || !hash_equals($expected, $response->getHeaderLine(self::SIGNATURE_HEADER))) {
      throw new AlgoApiException('Invalid Python API response signature.');
    }
  }

  /**
   * Validates the prediction: version, distinct numbers in the allowed ranges.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The requested version.
   * @param string $body
   *   The JSON body.
   *
   * @return array{balls: list<int>, lucky: int}
   *   The prediction, classic balls sorted.
   *
   * @throws \Drupal\jpf_algo\Exception\AlgoApiException
   *   Invalid JSON or prediction.
   */
  private function validate(Versions $version, string $body): array {
    try {
      $data = json_decode($body, TRUE, 3, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException $exception) {
      throw new AlgoApiException('Invalid Python API JSON.', previous: $exception);
    }

    if (!is_array($data) || ($data['version'] ?? NULL) !== $version->value) {
      throw new AlgoApiException('Invalid Python API prediction version.');
    }

    $balls = $this->validBalls($version, $data['balls'] ?? NULL);
    $lucky = $data['lucky'] ?? NULL;

    if ($balls === NULL || !is_int($lucky) || !in_array($lucky, Balls::luckyNumbers(), TRUE)) {
      throw new AlgoApiException('Invalid Python API prediction.');
    }

    return ['balls' => $balls, 'lucky' => $lucky];
  }

  /**
   * Validates the classic balls: count, range and uniqueness.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The requested version.
   * @param mixed $balls
   *   The decoded balls.
   *
   * @return list<int>|null
   *   The sorted balls, NULL if invalid.
   */
  private function validBalls(Versions $version, mixed $balls): ?array {
    if (!is_array($balls) || !array_is_list($balls) || count($balls) !== $version->drawnBalls()) {
      return NULL;
    }

    $numbers = $balls
      |> (static fn (array $values): array => array_filter(
        $values,
        static fn (mixed $ball): bool => is_int($ball) && in_array($ball, Balls::classicNumbers(), TRUE),
      ))
      |> (static fn (array $values): array => array_map(intval(...), $values))
      |> array_unique(...)
      |> array_values(...);

    if (count($numbers) !== count($balls)) {
      return NULL;
    }

    sort($numbers);

    return $numbers;
  }

}
