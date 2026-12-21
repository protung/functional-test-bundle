<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Test\Concern;

use Override;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Psl\File;
use Psl\Filesystem;
use Psl\SecureRandom;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\DriverConfigurator;
use Speicher210\FunctionalTestBundle\Test\KernelTestCase;

use function sys_get_temp_dir;

final class UsesTestFilesTest extends TestCase
{
    private const string PDF_CONTENT = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n1 0 obj";

    /** @var non-empty-string */
    private string $directory;

    /** @var non-empty-string */
    private string $expectedFile;

    #[Override]
    protected function setUp(): void
    {
        $this->directory    = sys_get_temp_dir() . '/uses-test-files-' . SecureRandom\string(8);
        $this->expectedFile = $this->directory . '/Expected/testName-1.pdf';

        Filesystem\create_directory($this->directory . '/Expected');
    }

    #[Override]
    protected function tearDown(): void
    {
        DriverConfigurator::disableOutputUpdater();

        Filesystem\delete_directory($this->directory, recursive: true);
    }

    public function testAssertStringEqualsExpectedFilePassesForTheSameContent(): void
    {
        File\write($this->expectedFile, self::PDF_CONTENT);

        $this->assertStringsEqualExpectedFiles('pdf', self::PDF_CONTENT);
    }

    public function testAssertStringEqualsExpectedFileComparesWithTheNextExpectedFile(): void
    {
        File\write($this->directory . '/Expected/testName-1.csv', "id\n1\n");
        File\write($this->directory . '/Expected/testName-2.csv', "id\n2\n");

        $this->assertStringsEqualExpectedFiles('csv', "id\n1\n", "id\n2\n");
    }

    public function testAssertStringEqualsExpectedFileFailsForAMissingFile(): void
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('Failed asserting that file "' . $this->expectedFile . '" exists.');

        try {
            $this->assertStringsEqualExpectedFiles('pdf', self::PDF_CONTENT);
        } finally {
            self::assertFileDoesNotExist($this->expectedFile);
        }
    }

    public function testAssertStringEqualsExpectedFileFailsForOtherContent(): void
    {
        File\write($this->expectedFile, self::PDF_CONTENT);

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('The string has 30 bytes, the file 22. The first difference is at offset 22.');

        try {
            $this->assertStringsEqualExpectedFiles('pdf', self::PDF_CONTENT . "\n2 0 obj");
        } finally {
            self::assertSame(self::PDF_CONTENT, File\read($this->expectedFile));
        }
    }

    public function testAssertStringEqualsExpectedFileWritesAMissingFileWithTheUpdater(): void
    {
        DriverConfigurator::createDrivers([], []);
        DriverConfigurator::enableOutputUpdater();

        $this->expectException(ExpectationFailedException::class);

        try {
            $this->assertStringsEqualExpectedFiles('pdf', self::PDF_CONTENT);
        } finally {
            self::assertSame(self::PDF_CONTENT, File\read($this->expectedFile));
        }
    }

    public function testAssertStringEqualsExpectedFileUpdatesTheFileWithTheUpdater(): void
    {
        DriverConfigurator::createDrivers([], []);
        DriverConfigurator::enableOutputUpdater();
        File\write($this->expectedFile, self::PDF_CONTENT);

        $this->expectException(ExpectationFailedException::class);

        try {
            $this->assertStringsEqualExpectedFiles('pdf', self::PDF_CONTENT . "\n2 0 obj");
        } finally {
            self::assertSame(self::PDF_CONTENT . "\n2 0 obj", File\read($this->expectedFile));
        }
    }

    /**
     * @param non-empty-string $type
     * @param string           ...$contents The content of each assertion, in the order of the test.
     */
    private function assertStringsEqualExpectedFiles(string $type, string ...$contents): void
    {
        $testCase = new class ('testName') extends KernelTestCase
        {
            public static string $directory = '';

            /**
             * @param non-empty-string $type
             */
            public function check(string $actual, string $type): void
            {
                $this->assertStringEqualsExpectedFile($actual, $type);
            }

            #[Override]
            protected function getTestDirectory(): string
            {
                return self::$directory;
            }
        };

        $testCase::$directory = $this->directory;

        foreach ($contents as $content) {
            $testCase->check($content, $type);
        }
    }
}
