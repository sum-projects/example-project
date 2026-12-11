<?php declare(strict_types=1);

namespace App\Tests\Unit\Leads\Domain\Failure;

use App\Leads\Domain\Failure\EstimatedValueNotPositive;
use App\Leads\Domain\Failure\InvalidCompanyName;
use App\Leads\Domain\Failure\InvalidDisqualificationReason;
use App\Leads\Domain\Failure\InvalidPersonName;
use App\Leads\Domain\Failure\LeadAlreadyClosed;
use App\Leads\Domain\Failure\LeadEmailAlreadyTaken;
use App\Leads\Domain\Failure\LeadHasNoOwner;
use App\Leads\Domain\Failure\LeadNotContacted;
use App\Leads\Domain\Failure\LeadNotFound;
use App\Leads\Domain\Failure\LeadNotNew;
use App\Leads\Domain\Failure\LeadNotQualified;
use App\Leads\Domain\Failure\UnknownLeadSource;
use App\Leads\Domain\LeadId;
use App\Leads\Domain\LeadStatus;
use App\Shared\Domain\Failure\Conflict;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Failure\InvalidValue;
use App\Shared\Domain\Failure\NotFound;
use App\Tests\Support\Leads\LeadMother;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The type and the code of a failure are what a client sees of it: the status and the problem type.
 */
final class LeadFailuresTest extends TestCase
{
    /**
     * @return iterable<string, array{Failure, class-string<Failure>}>
     */
    public static function failures(): iterable
    {
        yield 'lead-not-found' => [LeadNotFound::withId(LeadId::fromString(LeadMother::ID)), NotFound::class];
        yield 'lead-email-already-taken' => [LeadEmailAlreadyTaken::byAnotherLead(), Conflict::class];
        yield 'lead-already-closed' => [LeadAlreadyClosed::becauseInStatus(LeadStatus::Converted), Conflict::class];
        yield 'lead-not-new' => [LeadNotNew::becauseInStatus(LeadStatus::Contacted), Conflict::class];
        yield 'lead-has-no-owner' => [LeadHasNoOwner::becauseNoneAssigned(), Conflict::class];
        yield 'lead-not-contacted' => [LeadNotContacted::becauseInStatus(LeadStatus::New), Conflict::class];
        yield 'lead-not-qualified' => [LeadNotQualified::becauseInStatus(LeadStatus::New), Conflict::class];
        yield 'estimated-value-not-positive' => [EstimatedValueNotPositive::becauseZeroOrLess(), InvalidValue::class];
        yield 'invalid-person-name' => [InvalidPersonName::becauseMalformed(), InvalidValue::class];
        yield 'invalid-company-name' => [InvalidCompanyName::becauseMalformed(), InvalidValue::class];
        yield 'invalid-disqualification-reason' => [InvalidDisqualificationReason::becauseMalformed(), InvalidValue::class];
        yield 'unknown-lead-source' => [UnknownLeadSource::becauseNotListed(), InvalidValue::class];
    }

    /**
     * @param class-string<Failure> $type
     */
    #[DataProvider('failures')]
    public function test_a_failure_has_the_type_and_the_code_of_the_domain_model(Failure $failure, string $type): void
    {
        self::assertInstanceOf($type, $failure);
        self::assertSame($this->dataName(), $failure->failureCode);
    }
}
