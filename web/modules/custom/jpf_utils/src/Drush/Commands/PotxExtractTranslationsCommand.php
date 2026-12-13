<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Drush\Commands;

use Drupal\jpf_utils\Command\PotxExtractTranslationsCommand as BasePotxExtractTranslationsCommand;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Runs the extraction of the translations in Drush 13.
 *
 * Drush 13 only finds commands in this namespace, vendor/bin/dr runs the
 * parent class. Attributes are not inherited, so the parent one is repeated,
 * with literal values: Upgrade Status reads the command name from this file.
 */
#[AsCommand(
  name: 'potx:extract-translations',
  description: 'Extracts translations for Drupal projects using the potx module.',
  aliases: ['pet'],
)]
final class PotxExtractTranslationsCommand extends BasePotxExtractTranslationsCommand {

  use AutowireTrait;

}
