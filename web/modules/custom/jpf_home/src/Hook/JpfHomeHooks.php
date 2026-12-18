<?php

declare(strict_types=1);

namespace Drupal\jpf_home\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for jpf_home.
 */
final readonly class JpfHomeHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'homepage' => [
        'variables' => [
          'last_draw' => [
            'balls' => [],
            'lucky' => NULL,
          ],
          'last_draw_date' => NULL,
          'last_predict' => [
            'balls' => [],
            'lucky' => NULL,
          ],
          'next_predict' => [
            'balls' => [],
            'lucky' => NULL,
          ],
          'next_draw_date' => NULL,
        ],
        'template' => 'homepage',
      ],
    ];
  }

}
