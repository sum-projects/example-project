<?php declare(strict_types=1);

namespace App\Delivery\Api\Security;

use App\Shared\Domain\SalesRepId;
use Override;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class AuthenticatedRepresentative implements UserInterface
{
    public const string ROLE = 'ROLE_SALES_REPRESENTATIVE';

    public function __construct(public SalesRepId $id)
    {
    }

    #[Override]
    public function getRoles(): array
    {
        return [self::ROLE];
    }

    #[Override]
    public function getUserIdentifier(): string
    {
        /** @var non-empty-string $identifier */
        $identifier = $this->id->value;

        return $identifier;
    }
}
