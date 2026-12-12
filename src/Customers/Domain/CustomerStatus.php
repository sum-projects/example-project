<?php declare(strict_types=1);

namespace App\Customers\Domain;

enum CustomerStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
