<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Constraint;

use PHPUnit\Framework\Constraint\Constraint;
use Psl\File;
use Psl\Str;
use SebastianBergmann\Comparator\ComparisonFailure;

use function is_string;
use function strlen;
use function strspn;

/**
 * Compares a string with the content of a file byte by byte.
 *
 * Only text gets a diff. Binary content is described by its size, because PHPUnit puts the values of a comparison failure as they are into the TeamCity output.
 */
final class StringEqualsFile extends Constraint
{
    /**
     * @param non-empty-string $expectedFile
     */
    public function __construct(private readonly string $expectedFile)
    {
    }

    public function evaluate(mixed $other, string $description = '', bool $returnResult = false): bool|null
    {
        $success = $this->matches($other);

        if ($returnResult) {
            return $success;
        }

        if ($success) {
            return null;
        }

        $comparisonFailure = null;
        $expected          = File\read($this->expectedFile);
        if (is_string($other) && self::isText($expected) && self::isText($other)) {
            $comparisonFailure = new ComparisonFailure($expected, $other, "'" . $expected . "'", "'" . $other . "'");
        }

        $this->fail($other, $description, $comparisonFailure);
    }

    public function toString(): string
    {
        return Str\format('is identical to the content of "%s"', $this->expectedFile);
    }

    protected function matches(mixed $other): bool
    {
        return $other === File\read($this->expectedFile);
    }

    protected function failureDescription(mixed $other): string
    {
        if (is_string($other)) {
            return 'the string ' . $this->toString();
        }

        return parent::failureDescription($other);
    }

    protected function additionalFailureDescription(mixed $other): string
    {
        $expected = File\read($this->expectedFile);
        if (! is_string($other) || (self::isText($expected) && self::isText($other))) {
            return parent::additionalFailureDescription($other);
        }

        return Str\format(
            'The string has %d bytes, the file %d. The first difference is at offset %d.',
            strlen($other),
            strlen($expected),
            // XOR gives "\0" for every equal byte, up to the length of the shorter string.
            strspn($expected ^ $other, "\0"),
        );
    }

    private static function isText(string $content): bool
    {
        return Str\is_utf8($content) && ! Str\contains($content, "\0");
    }
}
