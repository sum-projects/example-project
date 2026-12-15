<?php declare(strict_types=1);

namespace App\Delivery\Api\Security;

use App\Shared\Domain\Failure\InvalidIdentifier;
use App\Shared\Domain\SalesRepId;
use Override;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\AttributesBasedUserProviderInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @implements AttributesBasedUserProviderInterface<AuthenticatedRepresentative>
 */
final readonly class RepresentativeProvider implements AttributesBasedUserProviderInterface
{
    /**
     * @param array<mixed> $attributes
     */
    #[Override]
    public function loadUserByIdentifier(string $identifier, array $attributes = []): AuthenticatedRepresentative
    {
        try {
            return new AuthenticatedRepresentative(SalesRepId::fromString($identifier));
        } catch (InvalidIdentifier $invalidSubject) {
            $notFound = new UserNotFoundException($invalidSubject->getMessage(), previous: $invalidSubject);
            $notFound->setUserIdentifier($identifier);

            throw $notFound;
        }
    }

    #[Override]
    public function refreshUser(UserInterface $user): never
    {
        throw new UnsupportedUserException('Nothing is stored between requests, so a user is never refreshed.');
    }

    #[Override]
    public function supportsClass(string $class): bool
    {
        return AuthenticatedRepresentative::class === $class;
    }
}
