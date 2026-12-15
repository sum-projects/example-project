<?php declare(strict_types=1);

namespace App\Customers\Infrastructure\ReadModel;

use App\Customers\Application\Query\CustomerReadModel;
use App\Customers\Contracts\Query\CustomerList;
use App\Customers\Contracts\Query\CustomerView;
use App\Customers\Contracts\Query\ListCustomers;
use Doctrine\DBAL\Connection;
use Override;
use UnexpectedValueException;

final readonly class DbalCustomerReadModel implements CustomerReadModel
{
    private const string COLUMNS = <<<'SQL'
        id, first_name, last_name, email, company_name, status, lead_id,
        to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS created_at,
        to_char(updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS updated_at
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function find(string $customerId): ?CustomerView
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM customers.customer WHERE id = :id',
            ['id' => $customerId],
        );

        return false === $row ? null : $this->view($row);
    }

    #[Override]
    public function list(ListCustomers $query): CustomerList
    {
        $where = '';
        $parameters = [];

        if (null !== $query->status) {
            $where = ' WHERE status = :status';
            $parameters['status'] = $query->status;
        }

        $total = (int) self::string($this->connection->fetchOne('SELECT count(*) FROM customers.customer'.$where, $parameters));

        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM customers.customer'.$where.' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset',
            $parameters + ['limit' => $query->perPage, 'offset' => ($query->page - 1) * $query->perPage],
        );

        return new CustomerList(array_map($this->view(...), $rows), $query->page, $query->perPage, $total);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function view(array $row): CustomerView
    {
        return new CustomerView(
            self::string($row['id']),
            self::string($row['first_name']),
            self::string($row['last_name']),
            self::string($row['email']),
            null === $row['company_name'] ? null : self::string($row['company_name']),
            self::string($row['status']),
            self::string($row['lead_id']),
            self::string($row['created_at']),
            self::string($row['updated_at']),
        );
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) || \is_int($value) ? (string) $value : throw new UnexpectedValueException('A column of a customer is not a scalar.');
    }
}
