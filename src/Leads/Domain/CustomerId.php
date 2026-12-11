<?php declare(strict_types=1);

namespace App\Leads\Domain;

use App\Shared\Domain\Identifier;

/*
 * Names an aggregate of another module, which is known here by its identifier only.
 */
final readonly class CustomerId extends Identifier
{
}
