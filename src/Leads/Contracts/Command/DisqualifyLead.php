<?php declare(strict_types=1);

namespace App\Leads\Contracts\Command;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DisqualifyLead
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $leadId,
        #[Assert\NotBlank(normalizer: 'mb_trim')]
        #[Assert\Length(max: 500, normalizer: 'mb_trim')]
        #[Assert\Regex(pattern: '/[^\P{Cc}\t\r\n]/u', message: 'This value contains a control character other than a tab or a line break.', match: false, normalizer: 'mb_trim')]
        public string $reason,
    ) {
    }
}
