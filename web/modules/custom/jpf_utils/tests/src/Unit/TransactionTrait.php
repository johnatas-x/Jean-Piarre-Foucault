<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Unit;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Transaction;
use Drupal\Core\Database\Transaction\TransactionManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;

/**
 * Real transactions bound to a mocked connection in unit tests.
 *
 * Must be used in a \PHPUnit\Framework\TestCase subclass.
 */
trait TransactionTrait {

  /**
   * Stubs the transactions started on a connection test double.
   *
   * @param \Drupal\Core\Database\Connection&\PHPUnit\Framework\MockObject\Stub $connection
   *   The connection stub or mock.
   *
   * @return \Drupal\Core\Database\Transaction\TransactionManagerInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The mocked transaction manager, to assert the commits ("unpile") and
   *   the rollbacks.
   */
  protected function mockTransactions(Connection&Stub $connection): TransactionManagerInterface&MockObject {
    $transaction_manager = $this->createMock(TransactionManagerInterface::class);
    $connection->method('transactionManager')->willReturn($transaction_manager);
    $connection->method('startTransaction')
      ->willReturnCallback(static fn (): Transaction => self::buildTransaction($connection));

    return $transaction_manager;
  }

  /**
   * Builds a real transaction (its destructor can't be mocked).
   *
   * The constructor registers a shutdown function: skipped, properties set in
   * the class scope.
   *
   * @param \Drupal\Core\Database\Connection $connection
   *   The connection, whose transaction manager is called by the transaction.
   *
   * @return \Drupal\Core\Database\Transaction
   *   The transaction, named "drupal_transaction" with ID "1".
   */
  private static function buildTransaction(Connection $connection): Transaction {
    $transaction = new \ReflectionClass(Transaction::class)->newInstanceWithoutConstructor();
    \Closure::bind(function () use ($connection): void {
      $this->connection = $connection;
      $this->name = 'drupal_transaction';
      $this->id = '1';
    }, $transaction, Transaction::class)();

    return $transaction;
  }

}
