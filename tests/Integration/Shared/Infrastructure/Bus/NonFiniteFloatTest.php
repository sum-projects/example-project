<?php declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Bus;

use App\Tests\Fixture\Command\PublishNoteStats;
use App\Tests\Fixture\Command\WriteNote;
use App\Tests\Support\FixtureSchema;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Sql;
use PHPUnit\Framework\Attributes\DataProvider;

final class NonFiniteFloatTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
        FixtureSchema::create($this->connection());
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function valuesJsonCannotCarry(): iterable
    {
        yield 'infinity' => [\INF];
        yield 'negative infinity' => [-\INF];
        yield 'not a number' => [\NAN];
    }

    #[DataProvider('valuesJsonCannotCarry')]
    public function test_publishing_a_value_json_cannot_carry_fails_the_command_and_stores_nothing(float $ratio): void
    {
        try {
            $this->commands()->dispatch(new PublishNoteStats($this->uuid(), $ratio));
            self::fail('The command should have failed.');
        } catch (\Throwable) {
            // Expected.
        }

        self::assertSame(0, FixtureSchema::noteCount($this->connection()));
        self::assertSame(0, Sql::int($this->connection(), 'SELECT COUNT(*) FROM shared.outbox'));
    }

    public function test_a_finite_value_is_published(): void
    {
        $this->commands()->dispatch(new PublishNoteStats($this->uuid(), 0.5));

        self::assertSame(1, Sql::int($this->connection(), "SELECT COUNT(*) FROM shared.outbox WHERE headers LIKE '%tests.note_stats.v1%'"));
    }

    public function test_the_next_command_works_after_one_that_published_a_value_json_cannot_carry(): void
    {
        try {
            $this->commands()->dispatch(new PublishNoteStats($this->uuid(), \NAN));
        } catch (\Throwable) {
            // Expected.
        }

        $this->commands()->dispatch(new WriteNote($this->uuid(), 'after'));

        self::assertSame(1, FixtureSchema::noteCount($this->connection()));
    }
}
