<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Contracts;

use App\Sales\Contracts\Query\ListDeals;
use App\Sales\Domain\DealStage;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Validator\Constraints\Choice;

final class ChoicesTest extends TestCase
{
    public function test_the_stage_in_the_filter_is_a_value_of_the_enum(): void
    {
        $attributes = new ReflectionProperty(ListDeals::class, 'stage')->getAttributes(Choice::class);
        self::assertCount(1, $attributes);

        self::assertSame(array_column(DealStage::cases(), 'value'), $attributes[0]->newInstance()->choices);
    }
}
