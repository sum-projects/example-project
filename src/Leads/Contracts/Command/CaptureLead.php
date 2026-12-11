<?php declare(strict_types=1);

namespace App\Leads\Contracts\Command;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CaptureLead
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: Assert\Uuid::V7_MONOTONIC)]
        public string $leadId,
        #[Assert\NotBlank(normalizer: 'mb_trim')]
        #[Assert\Length(max: 100, normalizer: 'mb_trim')]
        #[Assert\Regex(pattern: '/\p{Cc}/u', message: 'This value contains a control character.', match: false, normalizer: 'mb_trim')]
        public string $firstName,
        #[Assert\NotBlank(normalizer: 'mb_trim')]
        #[Assert\Length(max: 100, normalizer: 'mb_trim')]
        #[Assert\Regex(pattern: '/\p{Cc}/u', message: 'This value contains a control character.', match: false, normalizer: 'mb_trim')]
        public string $lastName,
        #[Assert\NotBlank]
        #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_HTML5, normalizer: 'trim')]
        #[Assert\Length(max: 254, normalizer: 'trim')]
        public string $email,
        #[Assert\NotBlank(allowNull: true, normalizer: 'mb_trim')]
        #[Assert\Length(max: 200, normalizer: 'mb_trim')]
        #[Assert\Regex(pattern: '/\p{Cc}/u', message: 'This value contains a control character.', match: false, normalizer: 'mb_trim')]
        public ?string $companyName,
        #[Assert\Choice(choices: ['website', 'referral', 'event', 'cold_call', 'other'])]
        public string $source,
    ) {
    }
}
