<?php declare(strict_types=1);

namespace App\Tools\CodingStandard;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use SlevomatCodingStandard\Helpers\AnnotationHelper;
use SlevomatCodingStandard\Helpers\DocCommentHelper;

final class NoCommentSniff implements Sniff
{
    public const string COMMENT = 'Comment';
    public const string DESCRIPTION = 'Description';
    public const string TAG = 'Tag';

    private const array TYPE_TAGS = [
        '@param',
        '@return',
        '@var',
        '@throws',
        '@template',
        '@template-covariant',
        '@template-contravariant',
        '@extends',
        '@implements',
        '@use',
    ];

    private const string STATIC_ANALYSIS_TAG_PREFIX = '@phpstan-';
    private const string SUPPRESSION_TAG_PREFIX = '@phpstan-ignore';

    /**
     * @return list<int|string>
     */
    #[Override]
    public function register(): array
    {
        return [\T_COMMENT, \T_DOC_COMMENT_OPEN_TAG];
    }

    #[Override]
    public function process(File $phpcsFile, int $stackPtr): void
    {
        if (self::isComment($phpcsFile, $stackPtr)) {
            $phpcsFile->addError('Name what the code does instead of commenting on it.', $stackPtr, self::COMMENT);

            return;
        }

        if (null !== DocCommentHelper::getDocCommentDescription($phpcsFile, $stackPtr)) {
            $phpcsFile->addError('A doc comment declares types only; prose belongs in a name.', $stackPtr, self::DESCRIPTION);
        }

        foreach (AnnotationHelper::getAnnotations($phpcsFile, $stackPtr) as $annotation) {
            if (!self::declaresTypes($annotation->getName())) {
                $phpcsFile->addError(\sprintf('The tag %s declares no type.', $annotation->getName()), $annotation->getStartPointer(), self::TAG);
            } elseif ('' !== self::descriptionOf($annotation->getValue())) {
                $phpcsFile->addError(\sprintf('The tag %s carries prose after its type.', $annotation->getName()), $annotation->getStartPointer(), self::DESCRIPTION);
            }
        }
    }

    private static function isComment(File $phpcsFile, int $stackPtr): bool
    {
        $token = $phpcsFile->getTokens()[$stackPtr] ?? null;

        return \is_array($token) && \T_COMMENT === ($token['code'] ?? null);
    }

    private static function declaresTypes(string $tag): bool
    {
        return \in_array($tag, self::TYPE_TAGS, true)
            || (str_starts_with($tag, self::STATIC_ANALYSIS_TAG_PREFIX) && !str_starts_with($tag, self::SUPPRESSION_TAG_PREFIX));
    }

    private static function descriptionOf(object $tagValue): string
    {
        return property_exists($tagValue, 'description') && \is_string($tagValue->description) ? trim($tagValue->description) : '';
    }
}
