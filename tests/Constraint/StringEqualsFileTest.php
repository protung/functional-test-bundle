<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Constraint;

use Override;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Psl\File;
use Psl\Filesystem;
use Speicher210\FunctionalTestBundle\Constraint\StringEqualsFile;

final class StringEqualsFileTest extends TestCase
{
    /** @var non-empty-string */
    private string $expectedFile;

    #[Override]
    protected function setUp(): void
    {
        $this->expectedFile = Filesystem\create_temporary_file();
    }

    #[Override]
    protected function tearDown(): void
    {
        Filesystem\delete_file($this->expectedFile);
    }

    public function testMatchesTheSameText(): void
    {
        File\write($this->expectedFile, "id,name\n1,Jäne\n", File\WriteMode::Truncate);

        self::assertTrue(new StringEqualsFile($this->expectedFile)->evaluate("id,name\n1,Jäne\n", '', true));
    }

    public function testMatchesTheSameBinaryContent(): void
    {
        File\write($this->expectedFile, "\x89PNG\r\n\x1a\n\0\0\0\rIHDR", File\WriteMode::Truncate);

        self::assertTrue(new StringEqualsFile($this->expectedFile)->evaluate("\x89PNG\r\n\x1a\n\0\0\0\rIHDR", '', true));
    }

    public function testDoesNotMatchANumericStringThatIsOnlyEqual(): void
    {
        File\write($this->expectedFile, '1e3', File\WriteMode::Truncate);

        self::assertFalse(new StringEqualsFile($this->expectedFile)->evaluate('1000', '', true));
    }

    public function testFailsWithADiffForText(): void
    {
        File\write($this->expectedFile, "id,name\n1,Jane\n", File\WriteMode::Truncate);

        try {
            new StringEqualsFile($this->expectedFile)->evaluate("id,name\n1,John\n");
        } catch (ExpectationFailedException $exception) {
            self::assertSame(
                'Failed asserting that the string is identical to the content of "' . $this->expectedFile . '".',
                $exception->getMessage(),
            );
            self::assertNotNull($exception->getComparisonFailure());
            self::assertStringContainsString("-1,Jane\n+1,John\n", $exception->getComparisonFailure()->getDiff());

            return;
        }

        self::fail('The constraint did not fail.');
    }

    public function testFailsWithTheSizesForBinaryContent(): void
    {
        File\write($this->expectedFile, "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n1 0 obj", File\WriteMode::Truncate);

        try {
            new StringEqualsFile($this->expectedFile)->evaluate("%PDF-1.7\n%\xE2\xE3\xCF\xD3\n2 0 obj\n");
        } catch (ExpectationFailedException $exception) {
            self::assertSame(
                'Failed asserting that the string is identical to the content of "' . $this->expectedFile . '".' . "\n"
                . 'The string has 23 bytes, the file 22. The first difference is at offset 15.',
                $exception->getMessage(),
            );
            self::assertNull($exception->getComparisonFailure());

            return;
        }

        self::fail('The constraint did not fail.');
    }

    public function testFailsWithTheLengthOfTheShorterContentAsFirstDifferenceWhenOneStartsTheOther(): void
    {
        File\write($this->expectedFile, "\0\x01\x02", File\WriteMode::Truncate);

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('The string has 5 bytes, the file 3. The first difference is at offset 3.');

        new StringEqualsFile($this->expectedFile)->evaluate("\0\x01\x02\x03\x04");
    }
}
