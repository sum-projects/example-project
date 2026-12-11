<?php declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\UserInterface\Http\Response\JsonReplyRenderer;
use Symfony\Component\PropertyInfo\Extractor\ConstructorExtractor;
use Symfony\Component\PropertyInfo\Extractor\PhpDocExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\JsonSerializableNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

final class JsonReplies
{
    public static function renderer(): JsonReplyRenderer
    {
        $reflection = new ReflectionExtractor();
        $types = new PropertyInfoExtractor(
            listExtractors: [$reflection],
            typeExtractors: [new ConstructorExtractor([new PhpDocExtractor(), $reflection]), new PhpDocExtractor(), $reflection],
        );

        return new JsonReplyRenderer(new Serializer(
            [new JsonSerializableNormalizer(), new ObjectNormalizer(propertyTypeExtractor: $types)],
            [new JsonEncoder()],
        ));
    }
}
