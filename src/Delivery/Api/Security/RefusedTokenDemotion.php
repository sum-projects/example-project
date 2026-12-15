<?php declare(strict_types=1);

namespace App\Delivery\Api\Security;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Override;

#[AsMonologProcessor]
final readonly class RefusedTokenDemotion implements ProcessorInterface
{
    public const string REFUSED_TOKEN_MESSAGE = 'An error occurred while decoding and validating the token.';

    #[Override]
    public function __invoke(LogRecord $record): LogRecord
    {
        if (self::REFUSED_TOKEN_MESSAGE !== $record->message) {
            return $record;
        }

        $context = $record->context;
        unset($context['trace']);

        return $record->with(level: Level::Debug, context: $context);
    }
}
