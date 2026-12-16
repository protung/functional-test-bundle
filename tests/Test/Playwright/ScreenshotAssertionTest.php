<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Test\Playwright;

use Imagick;
use ImagickPixel;
use Override;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Playwright\Locator\Locator;
use Playwright\Locator\LocatorInterface;
use Playwright\Transport\TransportInterface;
use Psl\File;
use Psl\Filesystem;
use Psl\SecureRandom;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\DriverConfigurator;
use Speicher210\FunctionalTestBundle\Test\Playwright\E2ETestCase;

use function base64_encode;
use function sys_get_temp_dir;

final class ScreenshotAssertionTest extends TestCase
{
    /** @var non-empty-string */
    private string $directory;

    /** @var non-empty-string */
    private string $expectedFile;

    #[Override]
    protected function setUp(): void
    {
        // Not a virtual file system: Playwright takes only a path that starts with a slash for an absolute one.
        $this->directory    = sys_get_temp_dir() . '/screenshot-assertion-' . SecureRandom\string(8);
        $this->expectedFile = $this->directory . '/Expected/testName-1.webp';

        Filesystem\create_directory($this->directory . '/Expected');
    }

    #[Override]
    protected function tearDown(): void
    {
        DriverConfigurator::disableOutputUpdater();

        Filesystem\delete_directory($this->directory, recursive: true);
    }

    public function testPassesWhenTheElementLooksTheSame(): void
    {
        File\write($this->expectedFile, 'expected');

        $this->compare(['actual' => null, 'diff' => null, 'errorMessage' => null]);

        self::assertSame('expected', File\read($this->expectedFile));
    }

    public function testFailsWhenTheElementLooksDifferent(): void
    {
        File\write($this->expectedFile, 'expected');

        $failure = $this->compareAndFail(self::difference());

        self::assertStringContainsString('3 pixels are different.', $failure->getMessage());
        self::assertSame('expected', File\read($this->expectedFile));
    }

    #[RequiresPhpExtension('imagick')]
    public function testTheFailureListsTheLargestAreasThatDiffer(): void
    {
        File\write($this->expectedFile, 'expected');

        $diff = new Imagick();
        $diff->newImage(400, 40, new ImagickPixel('white'), 'png');
        for ($x = 0; $x < 200; $x += 20) {
            $diff->importImagePixels($x, 5, 1, 1, 'RGB', Imagick::PIXEL_CHAR, [255, 0, 0]);
        }

        $diff->importImagePixels(300, 10, 2, 2, 'RGB', Imagick::PIXEL_CHAR, [255, 0, 0, 255, 0, 0, 255, 0, 0, 255, 0, 0]);
        $diff->importImagePixels(305, 14, 1, 1, 'RGB', Imagick::PIXEL_CHAR, [255, 0, 0]);
        $diff->importImagePixels(350, 30, 1, 1, 'RGB', Imagick::PIXEL_CHAR, [255, 255, 0]);

        $failure = $this->compareAndFail(self::difference($diff->getImageBlob()));

        self::assertStringEndsWith(
            <<<'TEXT'

            Different areas, the largest first:
              x 300 to 305, y 10 to 14: 5 px
              x 0 to 0, y 5 to 5: 1 px
              x 20 to 20, y 5 to 5: 1 px
              x 40 to 40, y 5 to 5: 1 px
              x 60 to 60, y 5 to 5: 1 px
              x 80 to 80, y 5 to 5: 1 px
              x 100 to 100, y 5 to 5: 1 px
              x 120 to 120, y 5 to 5: 1 px
              x 140 to 140, y 5 to 5: 1 px
              x 160 to 160, y 5 to 5: 1 px
              and 1 more
            TEXT,
            $failure->getMessage(),
        );
    }

    public function testTheUpdaterWritesTheActualPictureAndTheTestStillFails(): void
    {
        self::enableTheUpdater();
        File\write($this->expectedFile, 'expected');

        $this->compareAndFail(self::difference());

        self::assertSame('actual', File\read($this->expectedFile));
    }

    public function testAMissingPictureIsNotWrittenWithoutTheUpdater(): void
    {
        try {
            $this->compare(['actual' => base64_encode('actual'), 'diff' => null, 'errorMessage' => null]);
        } catch (File\Exception\NotFoundException) {
            self::assertFileDoesNotExist($this->expectedFile);

            return;
        }

        self::fail('The missing picture was not noticed.');
    }

    public function testTheUpdaterWritesAMissingPictureAndTheTestStillFails(): void
    {
        self::enableTheUpdater();

        $failure = $this->compareAndFail(['actual' => base64_encode('actual'), 'diff' => null, 'errorMessage' => null]);

        self::assertStringContainsString("doesn't exist", $failure->getMessage());
        self::assertSame('actual', File\read($this->expectedFile));
    }

    private static function enableTheUpdater(): void
    {
        DriverConfigurator::createDrivers([], []);
        DriverConfigurator::enableOutputUpdater();
    }

    /**
     * @return array<string, string|null>
     */
    private static function difference(string|null $diff = null): array
    {
        return [
            'actual' => base64_encode('actual'),
            'diff' => $diff !== null ? base64_encode($diff) : null,
            'errorMessage' => '3 pixels are different.',
        ];
    }

    /**
     * @param array<string, string|null> $response What the browser answers.
     */
    private function compareAndFail(array $response): ExpectationFailedException
    {
        try {
            $this->compare($response);
        } catch (ExpectationFailedException $failure) {
            return $failure;
        }

        self::fail('assertMatchesScreenshot() did not fail.');
    }

    /**
     * @param array<string, string|null> $response What the browser answers.
     */
    private function compare(array $response): void
    {
        $transport = self::createStub(TransportInterface::class);
        $transport->method('send')->willReturn($response);

        $testCase = new class ('testName') extends E2ETestCase
        {
            public static string $directory = '';

            public function checkScreenshot(LocatorInterface $locator): void
            {
                $this->assertMatchesScreenshot($locator);
            }

            #[Override]
            protected function getTestDirectory(): string
            {
                return self::$directory;
            }

            #[Override]
            protected static function screenshotOutputDirectory(): string
            {
                return self::$directory . '/output';
            }
        };

        $testCase::$directory = $this->directory;

        $testCase->checkScreenshot(new Locator($transport, 'page', 'main'));
    }
}
