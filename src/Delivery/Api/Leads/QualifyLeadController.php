<?php declare(strict_types=1);

namespace App\Delivery\Api\Leads;

use App\Delivery\Api\Leads\Request\QualifyLeadRequest;
use App\Delivery\Api\ProblemDetailsListener;
use App\Delivery\Api\ResourceId;
use App\Leads\Contracts\Command\QualifyLead;
use App\Shared\Application\CommandBus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
#[Route(
    '/leads/{id}/qualify',
    name: 'leads_qualify',
    methods: ['POST'],
    defaults: [ProblemDetailsListener::VIOLATION_PROPERTIES => [
        'estimatedValueAmount' => 'estimatedValue.amount',
        'estimatedValueCurrency' => 'estimatedValue.currency',
    ]],
)]
final readonly class QualifyLeadController
{
    public function __construct(private CommandBus $commands)
    {
    }

    public function __invoke(ResourceId $id, #[MapRequestPayload(acceptFormat: 'json')] QualifyLeadRequest $request): Response
    {
        $this->commands->dispatch(new QualifyLead($id->value, $request->estimatedValue->amount, $request->estimatedValue->currency));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
