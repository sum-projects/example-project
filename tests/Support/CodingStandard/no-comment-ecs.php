<?php declare(strict_types=1);

use App\Tools\CodingStandard\NoCommentSniff;
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withRules([NoCommentSniff::class]);
