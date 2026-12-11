<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Contracts;

use App\Leads\Contracts\Command\CaptureLead;
use App\Leads\Contracts\Query\ListLeads;
use App\Leads\Domain\LeadSource;
use App\Leads\Domain\LeadStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\Choice;

/**
 * The contracts may not name an enum of the domain, so they repeat its values.
 */
final class ChoicesTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, string, list<string>}>
     */
    public static function choices(): iterable
    {
        $sources = array_column(LeadSource::cases(), 'value');

        yield 'the source of a captured lead' => [CaptureLead::class, 'source', $sources];
        yield 'the source in the filter' => [ListLeads::class, 'source', $sources];
        yield 'the status in the filter' => [ListLeads::class, 'status', array_column(LeadStatus::cases(), 'value')];
    }

    /**
     * @param class-string $message
     * @param list<string> $values
     */
    #[DataProvider('choices')]
    public function test_the_choices_are_the_values_of_the_enum(string $message, string $property, array $values): void
    {
        $attributes = new \ReflectionProperty($message, $property)->getAttributes(Choice::class);
        self::assertCount(1, $attributes);

        self::assertSame($values, $attributes[0]->newInstance()->choices);
    }
}
