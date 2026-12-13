<?php

/**
 * @file
 * Post update functions for jpf_store module.
 */

declare(strict_types=1);

/**
 * Keep only "id" as entity key for draw entity type.
 */
function jpf_store_post_update_entity_keys(): void {
  \Drupal::entityDefinitionUpdateManager()->updateEntityType(
    \Drupal::entityTypeManager()->getDefinition('draw'),
  );
}
