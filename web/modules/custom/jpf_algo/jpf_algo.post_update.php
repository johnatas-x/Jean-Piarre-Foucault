<?php

/**
 * @file
 * Post update functions for jpf_algo module.
 */

declare(strict_types=1);

/**
 * Keep only "id" as entity key for prediction entity type.
 */
function jpf_algo_post_update_entity_keys(): void {
  \Drupal::entityDefinitionUpdateManager()->updateEntityType(
    \Drupal::entityTypeManager()->getDefinition('prediction'),
  );
}
