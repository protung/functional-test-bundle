<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Test\Playwright;

use LogicException;
use PHPUnit\Framework\ExpectationFailedException;
use Playwright\Assertions\Failure\AssertionException;
use Playwright\Assertions\Options\ToHaveScreenshotOptions;
use Playwright\Console\ConsoleMessage;
use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;
use Playwright\PageError\PageErrorInterface;
use Playwright\Symfony\Test\PlaywrightTestCase;
use Playwright\Testing\Expect;
use Playwright\Testing\ExpectDecorator;
use Psl\File;
use Psl\Filesystem;
use Psl\SecureRandom;
use Psl\Str;
use Psl\Type;
use Psl\Vec;
use SebastianBergmann\Comparator\ComparisonFailure;
use Speicher210\FunctionalTestBundle\SnapshotUpdater;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\DriverConfigurator;
use Speicher210\FunctionalTestBundle\Test\Concern\AssertsResponseSnapshots;
use Speicher210\FunctionalTestBundle\Test\Concern\FunctionalTest;

/**
 * End-to-end tests in a real browser with Playwright, with the fixtures, service mocks and expected files of the bundle.
 *
 * The browser requests are handled in-process by the kernel of the test.
 */
abstract class E2ETestCase extends PlaywrightTestCase
{
    use AssertsResponseSnapshots;
    use FunctionalTest;

    private const int SETTLE_PERIOD = 50;

    /**
     * The token separates the state of one wait from the previous ones on the same page.
     */
    private const string NOTHING_IS_BUSY = <<<'JS'
        (arg) => {
            const now = performance.now();
            let wait = window.__speicher210NothingIsBusy;
            if (wait?.token !== arg.token) {
                wait = window.__speicher210NothingIsBusy = { token: arg.token, startedAt: now, busyAt: -Infinity };
            }

            if (document.querySelector('[aria-busy="true"]') !== null) {
                wait.busyAt = now;

                return false;
            }

            return now - wait.startedAt >= arg.quietPeriod && now - wait.busyAt >= arg.settlePeriod;
        }
        JS;

    protected function setUp(): void
    {
        self::backupLocale();

        parent::setUp();

        static::bootKernel();

        $this->mockServices();
        $this->loadTestFixtures();
    }

    protected function tearDown(): void
    {
        $this->closeDatabaseConnections();

        parent::tearDown();

        self::restoreLocale();

        $this->cleanupPHPUnit();
    }

    /**
     * Asserts that the page threw no uncaught JavaScript error and logged no console error since it was opened.
     *
     * Without a page, the current page of the test is checked.
     */
    final protected static function assertPageHasNoErrors(PageInterface|null $page = null): void
    {
        $page ??= self::getCurrentPage();

        // By default, Playwright only returns what happened since the last navigation.
        $pageErrors      = $page->pageErrors(['filter' => 'all']);
        $consoleMessages = $page->consoleMessages(['filter' => 'all']);

        self::assertSame(
            ['page errors' => [], 'console errors' => []],
            [
                'page errors' => Vec\map(
                    $pageErrors,
                    static fn (PageErrorInterface $error): string => $error->message(),
                ),
                'console errors' => Vec\map(
                    Vec\filter(
                        $consoleMessages,
                        static fn (ConsoleMessage $message): bool => $message->type() === 'error',
                    ),
                    static fn (ConsoleMessage $message): string => $message->text(),
                ),
            ],
        );
    }

    /**
     * Waits until no element of the page is marked with aria-busy, as Symfony UX Live Components and Turbo do while they load.
     *
     * Without a page, the current page of the test is checked.
     *
     * @param int<0, max> $quietPeriod Minimum wait in milliseconds, longer than the debounce of the Live Component models used.
     */
    final protected static function waitUntilNothingIsBusy(PageInterface|null $page = null, int $quietPeriod = 200): void
    {
        $page ??= self::getCurrentPage();

        // A Live Component starts its request only after a debounce: 0 ms for actions and on(change) models,
        // 150 ms by default for models updated on input. Right after the triggering event nothing is busy yet,
        // so the wait lasts at least the quiet period. After a request, the requests that a Live Component starts
        // itself, such as for emitted events, start within a few milliseconds, so it also lasts a settle period.
        $page->waitForFunction(
            self::NOTHING_IS_BUSY,
            ['token' => SecureRandom\string(16), 'quietPeriod' => $quietPeriod, 'settlePeriod' => self::SETTLE_PERIOD],
        );
    }

    /**
     * Asserts that a page or an element looks like the picture in the expected file of the test, a lossless WebP.
     *
     * Playwright takes the picture once the page has stopped changing. When it looks different, the expected picture,
     * the actual one and their difference are kept in the screenshot output directory.
     */
    final protected function assertMatchesScreenshot(
        LocatorInterface|PageInterface $subject,
        ToHaveScreenshotOptions|null $options = null,
    ): void {
        $expectedFile = $this->getExpectedContentFile('webp');

        // Playwright writes a missing picture on its own, also when the updater is not enabled.
        if (! Filesystem\is_file($expectedFile) && ! DriverConfigurator::isOutputUpdaterEnabled()) {
            throw File\Exception\NotFoundException::for($expectedFile);
        }

        try {
            new ExpectDecorator(new Expect($subject, outputDir: static::screenshotOutputDirectory()), $this)
                ->toHaveScreenshot($expectedFile, $options);
        } catch (AssertionException $exception) {
            $message    = $exception->getMessage();
            $actualFile = $exception->actual;

            // There is no actual picture when Playwright just wrote a missing one, or when it could not take any.
            if (Type\non_empty_string()->matches($actualFile)) {
                $message .= ScreenshotDifference::describe(Str\strip_suffix($actualFile, '-actual.webp') . '-diff.png');

                if (DriverConfigurator::isOutputUpdaterEnabled()) {
                    SnapshotUpdater::updateBinary(
                        new ComparisonFailure(File\read($expectedFile), File\read($actualFile), '', ''),
                        $expectedFile,
                    );
                }
            }

            // Without the comparison failure, because PHPUnit prints its raw binary content in the TeamCity output.
            throw new ExpectationFailedException($message);
        }
    }

    /**
     * Where the pictures of a failed screenshot assertion are kept. Playwright adds the name of the browser to it.
     */
    protected static function screenshotOutputDirectory(): string
    {
        return static::getKernel()->getProjectDir() . '/var/e2e-screenshots';
    }

    private static function getCurrentPage(): PageInterface
    {
        return static::getPlaywrightClient()->getPage() ?? throw new LogicException('The test has no open page.');
    }

    /**
     * Playwright's hook for loading fixtures is not supported, the fixtures of a test are declared with #[WithFixture] or a fixtures file.
     *
     * @param array<mixed> $fixtures
     */
    final protected function loadFixtures(array $fixtures): never
    {
        throw new LogicException(
            'E2ETestCase does not support loadFixtures(). Declare the fixtures with #[WithFixture] or in the fixtures file of the test.',
        );
    }
}
