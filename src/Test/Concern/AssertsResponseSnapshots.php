<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Test\Concern;

use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Psl\File;
use Psl\Json;
use SebastianBergmann\Comparator\ComparisonFailure;
use Speicher210\FunctionalTestBundle\Constraint\JsonContentMatches;
use Speicher210\FunctionalTestBundle\Constraint\ResponseContentMatchesFile;
use Speicher210\FunctionalTestBundle\SnapshotUpdater;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\DriverConfigurator;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\Exception\ActualNotSerializable;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\Exception\ExpectedNotSerializable;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compares the content of a response with an expected file or JSON content.
 *
 * @phpstan-require-extends TestCase
 */
trait AssertsResponseSnapshots
{
    /**
     * @param non-empty-string $type
     *
     * @return non-empty-string
     */
    abstract protected function getExpectedContentFile(string $type): string;

    /**
     * Get the expected response content file.
     *
     * @param non-empty-string $type The file type (txt, yml, etc).
     *
     * @return non-empty-string
     */
    protected function getExpectedResponseContentFile(string $type): string
    {
        return $this->getExpectedContentFile($type);
    }

    public static function assertResponseContentMatchesFile(
        Response $response,
        string $expectedFile,
        string $message = '',
    ): void {
        try {
            static::assertFileExists($expectedFile);
            static::assertThat($response, new ResponseContentMatchesFile($expectedFile), $message);
        } catch (ExpectationFailedException $e) {
            // The content of a BinaryFileResponse or a StreamedResponse is only known after sending it.
            $actual = $response->getContent();
            if ($actual !== false && $expectedFile !== '' && DriverConfigurator::isOutputUpdaterEnabled()) {
                try {
                    SnapshotUpdater::updateJson(
                        new ComparisonFailure(Json\decode(File\read($expectedFile), false), Json\decode($actual, false), '', ''),
                        $expectedFile,
                    );
                } catch (File\Exception\NotFoundException | Json\Exception\DecodeException | ActualNotSerializable | ExpectedNotSerializable) {
                    SnapshotUpdater::updateBinary(new ComparisonFailure(null, $actual, '', ''), $expectedFile);
                }
            }

            throw $e;
        }
    }

    public static function assertJsonResponseContent(
        Response $response,
        string $expectedContent,
        string $message = '',
    ): void {
        static::assertThat($response->getContent(), new JsonContentMatches($expectedContent), $message);
    }
}
