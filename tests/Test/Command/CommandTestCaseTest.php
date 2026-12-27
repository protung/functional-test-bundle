<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Test\Command;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Psl\File;
use Psl\Filesystem;
use Psl\SecureRandom;
use Psl\Str;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\DriverConfigurator;
use Speicher210\FunctionalTestBundle\Test\Command\CommandTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

use function sys_get_temp_dir;

final class CommandTestCaseTest extends TestCase
{
    /** @var non-empty-string */
    private string $directory;

    /** @var non-empty-string */
    private string $expectedFile;

    #[Override]
    protected function setUp(): void
    {
        $this->directory    = sys_get_temp_dir() . '/command-test-case-' . SecureRandom\string(8);
        $this->expectedFile = $this->directory . '/Expected/testName-1.txt';

        Filesystem\create_directory($this->directory . '/Expected');
    }

    #[Override]
    protected function tearDown(): void
    {
        DriverConfigurator::disableOutputUpdater();

        Filesystem\delete_directory($this->directory, recursive: true);
    }

    public function testOutputEqualToTheExpectedFilePasses(): void
    {
        File\write($this->expectedFile, "Done.\n2 users imported.");

        $this->assertOutputEqualsExpectedFile("Done.\n2 users imported.");
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMatchingOutput(): iterable
    {
        yield 'patterns inside of a text' => [
            "Token @string@ created for John Doe.\nIt is number @integer@.",
            "Token a1b2c3 created for John Doe.\nIt is number 42.",
        ];

        yield 'the same pattern on many lines, with and without an expander' => [
            "Token @string@\nCreated at @string@.isDateTime()\nOwner @string@",
            "Token a1b2c3\nCreated at 2026-12-27 10:00:00\nOwner John Doe",
        ];

        yield 'a text that only looks like a pattern' => [
            "Sent to @team@\nToken @string@",
            "Sent to @team@\nToken a1b2c3",
        ];

        yield 'a pattern in a JSON output' => ['{"id":"@string@"}', '{"id":"a1b2c3"}'];

        yield 'new lines at the end of a file without patterns' => ["Done.\n\n", 'Done.'];

        yield 'a new line at the end of a file with patterns' => ["Token @string@ created.\n", 'Token a1b2c3 created.'];

        yield 'an output too long for one regular expression' => [
            Str\repeat("One more line.\n", 10_000) . '@integer@ lines',
            Str\repeat("One more line.\n", 10_000) . '10000 lines',
        ];
    }

    #[DataProvider('provideMatchingOutput')]
    public function testOutputMatchingTheExpectedFilePasses(string $expected, string $output): void
    {
        File\write($this->expectedFile, $expected);

        $this->assertOutputEqualsExpectedFile($output);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideNotMatchingOutput(): iterable
    {
        yield 'another value than the pattern allows' => ['It is number @integer@.', 'It is number forty-two.'];

        yield 'another value than the expander allows' => ['Created at @string@.isDateTime()', 'Created at some point'];

        yield 'another text around the pattern' => ['Token @string@ created.', 'Token a1b2c3 deleted.'];

        yield 'more lines than expected' => ['Token @string@', "Token a1b2c3\nDone."];

        yield 'less lines than expected' => ["Token @string@\nDone.", 'Token a1b2c3'];

        yield 'spaces at the start of the file' => [' Done.', 'Done.'];

        yield 'one side of a text with ||' => ['Use a || b', 'Use a'];

        yield 'JSON with another order of the keys' => ['{"a":1,"b":2}', '{"b":2,"a":1}'];
    }

    #[DataProvider('provideNotMatchingOutput')]
    public function testOutputNotMatchingTheExpectedFileFailsWithADiff(string $expected, string $output): void
    {
        File\write($this->expectedFile, $expected . "\n");

        try {
            $this->assertOutputEqualsExpectedFile($output);
        } catch (ExpectationFailedException $e) {
            self::assertStringContainsString('Failed asserting that two strings are equal.', $e->getMessage());
            self::assertSame($expected, $e->getComparisonFailure()?->getExpected());
            self::assertSame($output, $e->getComparisonFailure()->getActual());

            return;
        }

        self::fail('The assertion should have failed.');
    }

    public function testOutputThatDoesNotMatchIsWrittenToTheExpectedFileWhenTheUpdaterIsEnabled(): void
    {
        File\write($this->expectedFile, 'It is number @integer@.');
        DriverConfigurator::createDrivers([], []);
        DriverConfigurator::enableOutputUpdater();

        try {
            $this->assertOutputEqualsExpectedFile('It is number forty-two.');
        } catch (ExpectationFailedException) {
            self::assertStringEqualsFile($this->expectedFile, 'It is number forty-two.');

            return;
        }

        self::fail('The assertion should have failed.');
    }

    public function testNoOutputNeedsNoExpectedFile(): void
    {
        $this->assertOutputEqualsExpectedFile('');

        self::assertFileDoesNotExist($this->expectedFile);
    }

    public function testOutputWithoutAnExpectedFileFails(): void
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('The command has output, but the expected file "' . $this->expectedFile . '" does not exist.');

        $this->assertOutputEqualsExpectedFile('Done.');
    }

    private function assertOutputEqualsExpectedFile(string $output): void
    {
        $testCase = new class ('testName') extends CommandTestCase
        {
            public static string $directory = '';

            /**
             * Named as the test case is, because PHPUnit's error handler looks the running test's method up.
             */
            public function testName(string $output): void
            {
                $command = new Command('test');
                $command->setCode(static function (InputInterface $input, OutputInterface $consoleOutput) use ($output): int {
                    $consoleOutput->write($output);

                    return Command::SUCCESS;
                });

                $commandTester = new CommandTester($command);
                $commandTester->execute([]);

                $this->assertCommandOutputEqualsFile($commandTester);
            }

            #[Override]
            protected function getTestDirectory(): string
            {
                return self::$directory;
            }
        };

        $testCase::$directory = $this->directory;

        $testCase->testName($output);

        $this->addToAssertionCount($testCase->numberOfAssertionsPerformed());
    }
}
