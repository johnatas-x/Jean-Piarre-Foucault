<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Unit;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\HookDependsOnModule;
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
  #[TestDox('toolbarAlter() appends the jpf_utils/toolbar library to the admin_toolbar_tools item')]
  public function toolbarAlterAppendsJpfUtilsLibrary(): void {
    $items = ['admin_toolbar_tools' => ['#attached' => ['library' => []]]];

    $this->hooks->toolbarAlter($items);

    $this->assertContains('jpf_utils/toolbar', $items['admin_toolbar_tools']['#attached']['library']);
  }

  #[Test]
  #[TestDox('toolbarAlter() is only registered when admin_toolbar_tools is installed')]
  public function toolbarAlterDependsOnAdminToolbarTools(): void {
    $attributes = new \ReflectionMethod(JpfUtilsHooks::class, 'toolbarAlter')->getAttributes(HookDependsOnModule::class);

    $this->assertCount(1, $attributes);
    $this->assertSame('admin_toolbar_tools', $attributes[0]->newInstance()->module);
  }

  #[Test]
  #[TestDox('toolbarAlter() leaves items untouched when admin_toolbar_tools is missing')]
  public function toolbarAlterIgnoresMissingAdminToolbarTools(): void {
    $items = ['other' => ['#weight' => 1]];

    $this->hooks->toolbarAlter($items);

    $this->assertSame(['other' => ['#weight' => 1]], $items);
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
