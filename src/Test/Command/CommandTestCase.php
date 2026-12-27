<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Test\Command;

use PHPUnit\Framework\ExpectationFailedException;
use Psl\Env;
use Psl\File;
use Psl\Str;
use Speicher210\FunctionalTestBundle\CoduoMatcherFactory;
use Speicher210\FunctionalTestBundle\SnapshotUpdater;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\DriverConfigurator;
use Speicher210\FunctionalTestBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

use function count;
use function file_exists;

abstract class CommandTestCase extends KernelTestCase
{
    /**
     * @param array<string|list<string>> $commandInput An array of command arguments and options
     * @param list<string>               $inputs       A list of strings representing each input passed to the command input stream
     */
    protected function assertCommand(
        string $commandName,
        array $commandInput,
        array $inputs = [],
        int $expectedStatusCode = Command::SUCCESS,
    ): CommandTester {
        $application = new Application(self::getKernel());

        $command       = $application->find($commandName);
        $commandTester = new CommandTester($command);

        $commandTester->setInputs($inputs);

        $originalColumns = Env\get_var('COLUMNS');
        Env\set_var('COLUMNS', '100');

        $statusCode = $commandTester->execute($commandInput);

        $originalColumns === null ? Env\remove_var('COLUMNS') : Env\set_var('COLUMNS', $originalColumns);

        self::assertSame($expectedStatusCode, $statusCode);

        $this->assertCommandOutputEqualsFile($commandTester);

        return $commandTester;
    }

    protected function assertCommandOutputEqualsFile(CommandTester $commandTester): void
    {
        $actual = $this->normalizedCommandOutput($commandTester);

        $expectedFile = $this->getExpectedContentFile('txt');

        try {
            if (file_exists($expectedFile)) {
                $expected = Str\Byte\trim_right(File\read($expectedFile), "\r\n");

                if (self::outputMatches($expected, $actual)) {
                    $this->addToAssertionCount(1);
                } else {
                    self::assertEquals($expected, $actual);
                }
            } else {
                // Commands without output do not need an expected file.
                self::assertSame('', $actual, Str\format('The command has output, but the expected file "%s" does not exist.', $expectedFile));
            }
        } catch (ExpectationFailedException $e) {
            $comparisonFailure = $e->getComparisonFailure();
            if ($comparisonFailure !== null && DriverConfigurator::isOutputUpdaterEnabled()) {
                SnapshotUpdater::updateText(
                    $comparisonFailure,
                    $expectedFile,
                );
            }

            throw $e;
        }
    }

    /**
     * Line by line, because php-matcher builds one regular expression from the whole text, and PCRE rejects it when the output is long.
     */
    private static function outputMatches(string $expected, string $actual): bool
    {
        $expectedLines = Str\Byte\split($expected, "\n");
        $actualLines   = Str\Byte\split($actual, "\n");

        if (count($expectedLines) !== count($actualLines)) {
            return false;
        }

        foreach ($expectedLines as $index => $expectedLine) {
            if ($expectedLine === $actualLines[$index]) {
                continue;
            }

            if (! CoduoMatcherFactory::getTextMatcher()->match($actualLines[$index], $expectedLine)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Remove unnecessary extra lines that could be added to the output depending on the size of the window in which test is executed.
     */
    private function normalizedCommandOutput(CommandTester $commandTester): string
    {
        return Str\trim($commandTester->getDisplay(true));
    }
}
