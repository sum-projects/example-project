<?php declare(strict_types=1);

namespace App\Tests\Unit\Customers\Contracts;

use App\Customers\Contracts\Query\ListCustomers;
use App\Customers\Domain\CustomerStatus;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Validator\Constraints\Choice;

final class ChoicesTest extends TestCase
{
    public function test_the_status_in_the_filter_is_a_value_of_the_enum(): void
    {
        $attributes = new ReflectionProperty(ListCustomers::class, 'status')->getAttributes(Choice::class);
        self::assertCount(1, $attributes);

        self::assertSame(array_column(CustomerStatus::cases(), 'value'), $attributes[0]->newInstance()->choices);
    }
}
