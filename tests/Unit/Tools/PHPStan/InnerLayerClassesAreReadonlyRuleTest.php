<?php declare(strict_types=1);

namespace App\Tests\Unit\Tools\PHPStan;

use App\Tools\PHPStan\InnerLayerClassesAreReadonlyRule;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<InnerLayerClassesAreReadonlyRule>
 */
final class InnerLayerClassesAreReadonlyRuleTest extends RuleTestCase
{
    use WritesSources;

    private const string REASON = 'In Domain, Application, Contracts and a channel\'s Request and Response, only an aggregate and an exception may be mutable.';

    #[Override]
    protected function getRule(): Rule
    {
        return new InnerLayerClassesAreReadonlyRule();
    }

    public function test_a_mutable_class_in_each_inner_layer_and_in_a_channel_dto_is_reported(): void
    {
        $this->analyse([$this->source('mutable', <<<'PHP'
            namespace App\Probe\Domain;

            final class Amount
            {
            }

            namespace App\Probe\Application\Command;

            final class DoSomethingHandler
            {
            }

            namespace App\Probe\Contracts\Command;

            final class DoSomething
            {
            }

            namespace App\Shared\Domain;

            abstract class ProbeBase
            {
            }

            namespace App\Delivery\Api\Probes\Request;

            final class SampleRequest
            {
            }

            namespace App\Delivery\Api\Probes\Response;

            final class SampleResponse
            {
            }
            PHP)], [
            ['D2: App\Probe\Domain\Amount must be a readonly class. '.self::REASON, 5],
            ['D2: App\Probe\Application\Command\DoSomethingHandler must be a readonly class. '.self::REASON, 11],
            ['D2: App\Probe\Contracts\Command\DoSomething must be a readonly class. '.self::REASON, 17],
            ['D2: App\Shared\Domain\ProbeBase must be a readonly class. '.self::REASON, 23],
            ['D2: App\Delivery\Api\Probes\Request\SampleRequest must be a readonly class. '.self::REASON, 29],
            ['D2: App\Delivery\Api\Probes\Response\SampleResponse must be a readonly class. '.self::REASON, 35],
        ]);
    }

    public function test_an_aggregate_an_exception_and_readonly_classes_pass(): void
    {
        $this->analyse([$this->source('allowed', <<<'PHP'
            namespace App\Probe\Domain;

            final class Sample extends \App\Shared\Domain\AggregateRoot
            {
            }

            final class SampleNotFound extends \RuntimeException
            {
            }

            final readonly class SampleName
            {
            }

            interface SampleRepository
            {
            }

            enum SampleStatus
            {
                case Open;
            }
            PHP)], []);
    }

    public function test_a_mutable_class_outside_the_inner_layers_and_channel_dtos_passes(): void
    {
        $this->analyse([$this->source('outside', <<<'PHP'
            namespace App\Probe\Infrastructure\Persistence;

            final class SampleRepositoryState
            {
            }

            namespace App\Delivery\Api\OpenApi;

            final class ProbePattern
            {
            }

            namespace App\Delivery\Api\Probes\Controller;

            final class SampleController
            {
            }
            PHP)], []);
    }
}
