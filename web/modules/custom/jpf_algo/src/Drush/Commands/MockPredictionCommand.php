<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Drush\Commands;

use Drupal\jpf_algo\Command\MockPredictionCommand as BaseMockPredictionCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Mock a prediction in the DB with Drush 13.
 *
 * Drush 13 only finds commands in this namespace, vendor/bin/dr runs the
 * parent class. Attributes are not inherited, so the parent one is repeated.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Mock a prediction in the DB.',
  aliases: ['mockpred'],
)]
final class MockPredictionCommand extends BaseMockPredictionCommand {

  use AutowireTrait;

}
