<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\ReadModel;

use UnexpectedValueException;

final readonly class DealColumns
{
    public const string SELECT = <<<'SQL'
        id, customer_id, lead_id, title, stage, owner_id, loss_reason,
        (value ->> 'amount')::bigint AS value_amount,
        value ->> 'currency' AS value_currency,
        to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS created_at,
        to_char(updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS updated_at,
        to_char(closed_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS closed_at
        SQL;

    public static function text(mixed $value): string
    {
        return \is_string($value) || \is_int($value) ? (string) $value : throw new UnexpectedValueException('A column of a deal is not a scalar.');
    }
}
