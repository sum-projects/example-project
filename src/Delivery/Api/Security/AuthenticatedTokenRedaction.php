<?php declare(strict_types=1);

namespace App\Delivery\Api\Security;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

#[AsMonologProcessor(channel: 'security')]
final readonly class AuthenticatedTokenRedaction implements ProcessorInterface
{
    #[Override]
    public function __invoke(LogRecord $record): LogRecord
    {
        $token = $record->context['token'] ?? null;
        if (!$token instanceof TokenInterface) {
            return $record;
        }

        return $record->with(context: ['token' => $token::class] + $record->context);
    }
}
