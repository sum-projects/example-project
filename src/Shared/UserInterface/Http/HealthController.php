<?php declare(strict_types=1);

namespace App\Shared\UserInterface\Http;

use App\Shared\Infrastructure\Health\HealthCheck;
use App\Shared\Infrastructure\Health\HealthStatus;
use App\Shared\UserInterface\Http\Response\JsonReply;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class HealthController
{
    /**
     * @param list<HealthCheck> $checksInReportedOrder
     */
    public function __construct(private array $checksInReportedOrder)
    {
    }

    #[Route('/health', name: 'health', methods: ['GET'])]
    public function __invoke(): JsonReply
    {
        $results = [];
        $requiredFailed = false;
        $optionalFailed = false;

        foreach ($this->checksInReportedOrder as $check) {
            $status = $check->check();
            $results[$check->name()] = $status->value;

            if (HealthStatus::Fail === $status) {
                $requiredFailed = $requiredFailed || $check->isRequired();
                $optionalFailed = $optionalFailed || !$check->isRequired();
            }
        }

        $report = new HealthReport(
            status: match (true) {
                $requiredFailed => 'fail',
                $optionalFailed => 'degraded',
                default => 'ok',
            },
            checks: $results,
        );

        return JsonReply::withStatus($report, $requiredFailed ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_OK)
            ->withHeader('Cache-Control', 'no-store');
    }
}
