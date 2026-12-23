<?php

declare(strict_types=1);

namespace App\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Forbids magic property access on Drupal entities and typed data.
 *
 * Property fetches ($entity->field) and nullsafe ones ($entity?->field); the
 * declared properties (e.g. $this->id of a config entity) are not magic.
 *
 * @implements \PHPStan\Rules\Rule<\PhpParser\Node\Expr>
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
    return Expr::class;
  }

  /**
   * {@inheritdoc}
   */
  public function processNode(Node $node, Scope $scope): array {
    if (!$node instanceof PropertyFetch && !$node instanceof NullsafePropertyFetch) {
      return [];
    }

    $caller_type = $scope->getType($node->var);

    // Untyped chained property fetch (unknown object, maybe an entity).
    if ($caller_type instanceof MixedType && self::isPropertyFetch($node->var)) {
      return [RuleErrorBuilder::message(self::ERROR_MESSAGE)->identifier(self::IDENTIFIER)->build()];
    }

    if (!$this->isDrupalData($caller_type) || $this->isDeclaredProperty($caller_type, $node->name)) {
      return [];
    }

    return [RuleErrorBuilder::message(self::ERROR_MESSAGE)->identifier(self::IDENTIFIER)->build()];
  }

  /**
   * Checks whether a node is a property fetch, nullsafe or not.
   *
   * @param \PhpParser\Node $node
   *   The node.
   *
   * @return bool
   *   TRUE for $object->property and $object?->property.
   */
  private static function isPropertyFetch(Node $node): bool {
    return $node instanceof PropertyFetch || $node instanceof NullsafePropertyFetch;
  }

  /**
   * Checks whether the type is an entity or typed data.
   *
   * @param \PHPStan\Type\Type $type
   *   The type of the property fetch caller.
   *
   * @return bool
   *   TRUE for an entity or typed data.
   */
  private function isDrupalData(Type $type): bool {
    $entity_type = new ObjectType('Drupal\Core\Entity\EntityInterface');
    $typed_data_type = new ObjectType('Drupal\Core\TypedData\TypedDataInterface');

    return $entity_type->isSuperTypeOf($type)->yes() || $typed_data_type->isSuperTypeOf($type)->yes();
  }

  /**
   * Checks whether the property is declared by the class (not magic).
   *
   * @param \PHPStan\Type\Type $type
   *   The type of the property fetch caller.
   * @param \PhpParser\Node\Identifier|\PhpParser\Node\Expr $name
   *   The property name (dynamic names are never declared).
   *
   * @return bool
   *   TRUE for a native property of the class.
   */
  private function isDeclaredProperty(Type $type, Identifier|Expr $name): bool {
    if (!$name instanceof Identifier) {
      return FALSE;
    }

    return array_any(
      $type->getObjectClassReflections(),
      static fn ($class_reflection) => $class_reflection->hasNativeProperty($name->toString()),
    );
  }

}
