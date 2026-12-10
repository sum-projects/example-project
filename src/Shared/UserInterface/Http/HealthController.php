<?php declare(strict_types=1);

namespace App\Shared\UserInterface\Http;

use App\Shared\Infrastructure\Health\HealthCheck;
use App\Shared\Infrastructure\Health\HealthStatus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class HealthController
{
    /**
     * @param list<HealthCheck> $checks in the order they are reported
     */
    public function __construct(private array $checks)
    {
    }

    #[Route('/health', name: 'health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $results = [];
        $requiredFailed = false;
        $optionalFailed = false;

        foreach ($this->checks as $check) {
            $status = $check->check();
            $results[$check->name()] = $status->value;

            if (HealthStatus::Fail === $status) {
                $requiredFailed = $requiredFailed || $check->isRequired();
                $optionalFailed = $optionalFailed || !$check->isRequired();
            }
        }

        return new JsonResponse(
            [
                'status' => match (true) {
                    $requiredFailed => 'fail',
                    $optionalFailed => 'degraded',
                    default => 'ok',
                },
                'checks' => $results,
            ],
            $requiredFailed ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_OK,
            ['Cache-Control' => 'no-store'],
        );
    }
}
