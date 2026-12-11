<?php declare(strict_types=1);

namespace App\Tests\Support\Leads;

/**
 * Texts at the edge of what a name, a company name or a reason may be. The value objects and
 * the constraints on the commands are tested with the same ones, because they have to agree.
 */
final readonly class LeadTexts
{
    /**
     * @param positive-int $maxLength
     *
     * @return iterable<string, array{string, string}> the text and what is left of it after trimming
     */
    public static function accepted(int $maxLength): iterable
    {
        yield 'one character' => ['A', 'A'];
        yield 'a zero' => ['0', '0'];
        yield 'letters outside ASCII and whitespace inside' => ["Zoë d'Ółć", "Zoë d'Ółć"];
        yield 'surrounding spaces, tabs and line breaks' => [" \t\r\nAda\n\r\t ", 'Ada'];
        yield 'surrounding no-break, em and ideographic spaces' => ["\u{00A0}\u{2003}Ada\u{3000}\u{00A0}", 'Ada'];
        yield 'a NUL around it, which trimming removes' => ["\0Ada\0", 'Ada'];
        yield 'the greatest length, in multibyte characters' => [str_repeat('ż', $maxLength), str_repeat('ż', $maxLength)];
        yield 'the greatest length with whitespace around it' => [
            "\u{00A0}".str_repeat('ż', $maxLength).' ',
            str_repeat('ż', $maxLength),
        ];
    }

    /**
     * @param positive-int $maxLength
     *
     * @return iterable<string, array{string}>
     */
    public static function refused(int $maxLength): iterable
    {
        yield 'nothing' => [''];
        yield 'only spaces' => ['   '];
        yield 'only no-break spaces' => ["\u{00A0}\u{00A0}"];
        yield 'one character too many' => [str_repeat('a', $maxLength + 1)];
        yield 'one multibyte character too many' => [str_repeat('ż', $maxLength + 1)];
        yield 'a NUL inside' => ["A\0da"];
        yield 'an escape inside' => ["A\e[31mda"];
        yield 'a control character at the start' => ["\x01Ada"];
        yield 'a control character at the end' => ["Ada\x7F"];
        yield 'a control character of the second block' => ["A\u{0080}da"];
    }

    /**
     * Not text at all. The database refuses them, and no constraint can: its normaliser has
     * replaced the broken bytes before it looks.
     *
     * @return iterable<string, array{string}>
     */
    public static function notUtf8(): iterable
    {
        yield 'bytes that are not UTF-8' => ["Jos\xE9"];
        yield 'bytes that are not UTF-8, with whitespace around them' => [" Jos\xE9 "];
    }
}
