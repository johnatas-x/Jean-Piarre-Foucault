<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Unit;

use Drupal\jpf_utils\Controller\PythonController;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(PythonController::class)]
#[Group('Custom')]
#[TestDox('Utils: PythonController unit')]
final class PythonControllerTest extends UnitTestCase {

  #[Test]
  #[TestDox('access() returns an empty, never cached, 204 response')]
  public function accessReturnsNoContent(): void {
    $response = new PythonController()->access();

    $this->assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
    $this->assertSame('', $response->getContent());
    $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
  }

}
