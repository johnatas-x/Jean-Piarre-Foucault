<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Unit;

use Drupal\Core\Form\FormStateInterface;
use Drupal\jpf_utils\Hook\JpfUtilsHooks;
use Drupal\jpf_utils\LoginHelper;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(JpfUtilsHooks::class)]
#[Group('Custom')]
#[TestDox('Utils: JpfUtilsHooks unit')]
final class JpfUtilsHooksTest extends UnitTestCase {

  private JpfUtilsHooks $hooks;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->hooks = new JpfUtilsHooks();
  }

  #[Test]
  #[TestDox('formUserLoginFormAlter() appends afterUserLogin callable to form #submit')]
  public function formUserLoginFormAlterAppendsSubmitCallback(): void {
    $form = ['#submit' => []];
    $form_state = $this->createMock(FormStateInterface::class);

    $this->hooks->formUserLoginFormAlter($form, $form_state, 'user_login_form');

    $this->assertContains([LoginHelper::class, 'afterUserLogin'], $form['#submit']);
  }

}
