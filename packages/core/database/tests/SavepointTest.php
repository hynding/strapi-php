<?php

declare(strict_types=1);

namespace Strapi\Database\Tests;

use PHPUnit\Framework\TestCase;
use Strapi\Database\Tests\Support\GetstartedDatabase;
use Strapi\Database\TransactionContext;

/** PHP-only: `Database::savepoint()` undoes its own work and events, the transaction goes on. */
final class SavepointTest extends TestCase
{
    public function testAFailingSavepointUndoesOnlyItsOwnWorkAndCommitCallbacks(): void
    {
        $db = GetstartedDatabase::create();
        $db->schema->sync();
        $committed = [];

        $db->transaction(static function () use ($db, &$committed): void {
            $db->query('api::tag.tag')->create(['data' => ['name' => 'kept']]);
            TransactionContext::onCommit(static function () use (&$committed): void {
                $committed[] = 'kept';
            });

            try {
                $db->savepoint(static function () use ($db, &$committed): void {
                    $db->query('api::tag.tag')->create(['data' => ['name' => 'undone']]);
                    TransactionContext::onCommit(static function () use (&$committed): void {
                        $committed[] = 'undone';
                    });
                    throw new \RuntimeException('entry failed');
                });
                self::fail('the savepoint rethrows');
            } catch (\RuntimeException $error) {
                self::assertSame('entry failed', $error->getMessage());
            }

            self::assertSame('also kept', $db->savepoint(static function () use ($db): string {
                $db->query('api::tag.tag')->create(['data' => ['name' => 'also kept']]);

                return 'also kept';
            }));
        });

        $names = array_column($db->query('api::tag.tag')->findMany(['orderBy' => 'id']), 'name');
        self::assertSame(['kept', 'also kept'], $names);
        self::assertSame(['kept'], $committed);
    }

    public function testTheOriginalErrorSurfacesWhenTheDatabaseAlreadyEndedTheTransaction(): void
    {
        $db = GetstartedDatabase::create();
        $db->schema->sync();
        $caught = null;

        try {
            $db->transaction(static function () use ($db, &$caught): void {
                try {
                    $db->savepoint(static function () use ($db): void {
                        // as MySQL does on a deadlock: the whole transaction is gone, savepoints included
                        $db->connection->executeStatement('ROLLBACK');
                        throw new \RuntimeException('deadlock');
                    });
                } catch (\Throwable $error) {
                    $caught = $error;
                    throw $error;
                }
            });
        } catch (\Throwable) {
            // how the connection reports the lost transaction is the driver's business
        }

        self::assertInstanceOf(\RuntimeException::class, $caught);
        self::assertSame('deadlock', $caught->getMessage());
    }

    public function testASavepointNeedsATransaction(): void
    {
        $this->expectException(\LogicException::class);
        GetstartedDatabase::create()->savepoint(static fn (): null => null);
    }
}
