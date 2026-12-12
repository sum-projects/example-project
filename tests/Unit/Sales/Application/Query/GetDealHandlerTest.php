<?php declare(strict_types=1);

namespace App\Tests\Unit\Sales\Application\Query;

use App\Sales\Application\Query\GetDealHandler;
use App\Sales\Contracts\Query\GetDeal;
use App\Sales\Domain\Failure\DealNotFound;
use App\Tests\Support\Sales\DealMother;
use App\Tests\Support\Sales\DealViewMother;
use App\Tests\Support\Sales\InMemoryDealReadModel;
use PHPUnit\Framework\TestCase;

final class GetDealHandlerTest extends TestCase
{
    public function test_the_view_of_the_deal_is_returned(): void
    {
        $view = DealViewMother::withId(DealMother::ID);
        $handler = new GetDealHandler(new InMemoryDealReadModel(
            DealViewMother::withId('0193a1b2-0000-7000-8000-0000000000d2'),
            $view,
        ));

        self::assertSame($view, $handler(new GetDeal(DealMother::ID)));
    }

    public function test_an_identifier_is_read_in_upper_case_too(): void
    {
        $view = DealViewMother::withId(DealMother::ID);
        $handler = new GetDealHandler(new InMemoryDealReadModel($view));

        self::assertSame($view, $handler(new GetDeal(strtoupper(DealMother::ID))));
    }

    public function test_an_unknown_deal_is_not_found(): void
    {
        try {
            new GetDealHandler(new InMemoryDealReadModel())(new GetDeal(DealMother::ID));
        } catch (DealNotFound $failure) {
            self::assertSame('deal-not-found', $failure->failureCode);
            self::assertSame(
                'No deal has the identifier "0193a1b2-0000-7000-8000-0000000000d1".',
                $failure->getMessage(),
            );

            return;
        }

        self::fail('A deal was found.');
    }
}
