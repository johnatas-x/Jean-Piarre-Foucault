<?php

declare(strict_types=1);

namespace App\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\PropertyFetch;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;

/**
 * Forbids magic property access on Drupal entities and typed data.
 *
 * @implements \PHPStan\Rules\Rule<\PhpParser\Node\Expr\PropertyFetch>
 */
final class ForbidMagicEntityPropertyRule implements Rule {

  /**
   * The error message.
   */
  private const string ERROR_MESSAGE = 'Magic property access on Drupal entities/typed data is forbidden. Add a type-hint and use get()/set()/hasField() or typed accessors instead.';

  /**
   * The error identifier.
   */
  private const string IDENTIFIER = 'drupal.noMagicEntityProperty';

  /**
   * {@inheritdoc}
   */
  public function getNodeType(): string {
    return PropertyFetch::class;
  }

  /**
   * {@inheritdoc}
   */
  public function processNode(Node $node, Scope $scope): array {
    $caller_type = $scope->getType($node->var);

    // Untyped chained property fetch on Drupal objects is still forbidden.
    if ($caller_type instanceof MixedType && $node->var instanceof PropertyFetch) {
      return [RuleErrorBuilder::message(self::ERROR_MESSAGE)->identifier(self::IDENTIFIER)->build()];
    }

    $entity_type = new ObjectType('Drupal\Core\Entity\EntityInterface');
    $typed_data_type = new ObjectType('Drupal\Core\TypedData\TypedDataInterface');

    if (
      !$entity_type->isSuperTypeOf($caller_type)->yes()
      && !$typed_data_type->isSuperTypeOf($caller_type)->yes()
    ) {
      return [];
    }

    return [RuleErrorBuilder::message(self::ERROR_MESSAGE)->identifier(self::IDENTIFIER)->build()];
  }

}
