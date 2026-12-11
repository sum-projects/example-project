<?php declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Domain\Failure\Conflict;
use App\Shared\Domain\Failure\Failure;
use App\Shared\Domain\Failure\InvalidValue;
use App\Shared\Domain\Failure\NotFound;

/**
 * Failures of each shared kind, with the code and the message a test gives them, for the tests of
 * code that treats a failure by its kind and knows no module's exception.
 */
final readonly class TestFailures
{
    /**
     * @param non-empty-string $code
     */
    public static function notFound(string $code, string $message): NotFound
    {
        return new class($code, $message) extends NotFound {
            /** @param non-empty-string $code */
            public function __construct(string $code, string $message)
            {
                parent::__construct($code, $message);
            }
        };
    }

    /**
     * @param non-empty-string $code
     */
    public static function conflict(string $code, string $message): Conflict
    {
        return new class($code, $message) extends Conflict {
            /** @param non-empty-string $code */
            public function __construct(string $code, string $message)
            {
                parent::__construct($code, $message);
            }
        };
    }

    /**
     * @param non-empty-string $code
     */
    public static function invalid(string $code, string $message): InvalidValue
    {
        return new class($code, $message) extends InvalidValue {
            /** @param non-empty-string $code */
            public function __construct(string $code, string $message)
            {
                parent::__construct($code, $message);
            }
        };
    }

    /**
     * A failure that is none of the shared kinds.
     *
     * @param non-empty-string $code
     */
    public static function ofNoKind(string $code, string $message): Failure
    {
        return new class($code, $message) extends Failure {
            /** @param non-empty-string $code */
            public function __construct(string $code, string $message)
            {
                parent::__construct($code, $message);
            }
        };
    }
}
