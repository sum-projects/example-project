<?php declare(strict_types=1);

namespace App\Delivery\Api\Security;

use App\Delivery\Api\ProblemDetails\ProblemFactory;
use App\Shared\UserInterface\Http\Response\JsonReply;
use App\Shared\UserInterface\Http\Response\JsonReplyRenderer;
use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final readonly class BearerChallenge implements AuthenticationEntryPointInterface, AuthenticationFailureHandlerInterface
{
    public const string REALM_CHALLENGE = 'Bearer realm="crm-api"';
    public const string INVALID_TOKEN_CHALLENGE = 'Bearer realm="crm-api", error="invalid_token"';

    private const string NO_TOKEN_DETAIL = 'The request carries no access token.';
    private const string INVALID_TOKEN_DETAIL = 'The access token is invalid or has expired.';

    public function __construct(
        private ProblemFactory $problems,
        private JsonReplyRenderer $renderer,
        private LoggerInterface $logger,
    ) {
    }

    #[Override]
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->challenge($request, self::NO_TOKEN_DETAIL, self::REALM_CHALLENGE);
    }

    #[Override]
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $this->logger->info('A request was refused for its access token.', [
            'exception' => $exception::class,
            'reason' => ($exception->getPrevious() ?? $exception)::class.': '.($exception->getPrevious() ?? $exception)->getMessage(),
        ]);

        return $this->challenge($request, self::INVALID_TOKEN_DETAIL, self::INVALID_TOKEN_CHALLENGE);
    }

    private function challenge(Request $request, string $detail, string $challenge): Response
    {
        $problem = $this->problems->unauthorized($request->getPathInfo(), $detail);

        return $this->renderer->render(JsonReply::problem($problem, $problem->status, ['WWW-Authenticate' => $challenge]));
    }
}
