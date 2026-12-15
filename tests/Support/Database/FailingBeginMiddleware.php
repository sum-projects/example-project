<?php declare(strict_types=1);

namespace App\Tests\Support\Database;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Override;
use SensitiveParameter;

#[AsMiddleware]
final readonly class FailingBeginMiddleware implements Middleware
{
    public function __construct(private BeginFailureSwitch $switch)
    {
    }

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        $switch = $this->switch;

        return new class($driver, $switch) extends AbstractDriverMiddleware {
            public function __construct(Driver $wrapped, private readonly BeginFailureSwitch $switch)
            {
                parent::__construct($wrapped);
            }

            #[Override]
            public function connect(#[SensitiveParameter] array $params): Connection
            {
                $switch = $this->switch;

                return new class(parent::connect($params), $switch) extends AbstractConnectionMiddleware {
                    public function __construct(Connection $wrapped, private readonly BeginFailureSwitch $switch)
                    {
                        parent::__construct($wrapped);
                    }

                    #[Override]
                    public function beginTransaction(): void
                    {
                        if ($this->switch->failures > 0) {
                            --$this->switch->failures;

                            throw new RefusedBegin('BEGIN refused for a reason of its own.');
                        }

                        parent::beginTransaction();
                    }
                };
            }
        };
    }
}
