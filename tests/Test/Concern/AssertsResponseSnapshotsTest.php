<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Test\Concern;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Psl\File;
use Psl\Filesystem;
use Psl\SecureRandom;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\Driver\Json;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\DriverConfigurator;
use Speicher210\FunctionalTestBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

use function sys_get_temp_dir;

final class AssertsResponseSnapshotsTest extends TestCase
{
    /** @var non-empty-string */
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/asserts-response-snapshots-' . SecureRandom\string(8);

        Filesystem\create_directory($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        DriverConfigurator::disableOutputUpdater();

        Filesystem\delete_directory($this->directory, recursive: true);
    }

    public function testAssertResponseContentMatchesFileChangesNothingWithoutTheUpdater(): void
    {
        $expectedFile = $this->createExpectedFile('page.html', '<p>Old</p>');

        $this->assertContentDoesNotMatchFile(new Response('<p>New</p>'), $expectedFile);
        $this->assertContentDoesNotMatchFile(new Response('<p>New</p>'), $this->directory . '/missing.html');

        self::assertSame('<p>Old</p>', File\read($expectedFile));
        self::assertFileDoesNotExist($this->directory . '/missing.html');
    }

    /**
     * @return iterable<string, array{non-empty-string, string|null, string, string}>
     */
    public static function provideUpdatedFiles(): iterable
    {
        yield 'other content' => ['page.html', "<p>Old</p>\n", "<p>New</p>\n", "<p>New</p>\n"];
        yield 'missing file' => ['page.html', null, "<p>New</p>\n", "<p>New</p>\n"];
        yield 'binary content' => ['invoice.pdf', "%PDF-1.7\n\xE2\xE3", "%PDF-1.7\n\xE2\xE4", "%PDF-1.7\n\xE2\xE4"];
        yield 'JSON with patterns' => [
            'user.jsonld',
            '{"id": "@integer@", "name": "John", "roles": []}',
            '{"id":7,"name":"Jane","roles":[]}',
            "{\n  \"id\": \"@integer@\",\n  \"name\": \"Jane\",\n  \"roles\": []\n}",
        ];

        yield 'missing file for JSON' => ['user.json', null, '{"id":7}', '{"id":7}'];
        yield 'JSON replaced with other content' => ['user.json', '{"id": "@integer@"}', '<h1>Error</h1>', '<h1>Error</h1>'];
        yield 'JSON replaced with a number' => ['user.json', '{"id": "@integer@"}', '7', '7'];
        yield 'file with invalid JSON' => ['user.json', '{"id": 1,}', '{"id":7}', '{"id":7}'];
    }

    /**
     * @param non-empty-string $fileName
     */
    #[DataProvider('provideUpdatedFiles')]
    public function testAssertResponseContentMatchesFileUpdatesTheFileWithTheUpdater(
        string $fileName,
        string|null $expectedContent,
        string $actualContent,
        string $updatedContent,
    ): void {
        $this->enableUpdater();
        $expectedFile = $expectedContent !== null ? $this->createExpectedFile($fileName, $expectedContent) : $this->directory . '/' . $fileName;
        $response     = new Response($actualContent);

        $this->assertContentDoesNotMatchFile($response, $expectedFile);

        self::assertSame($updatedContent, File\read($expectedFile));
        WebTestCase::assertResponseContentMatchesFile($response, $expectedFile);
    }

    public function testAssertResponseContentMatchesFileKeepsTheFileForContentThatIsOnlyKnownAfterSending(): void
    {
        $this->enableUpdater();
        $expectedFile = $this->createExpectedFile('page.html', '<p>Old</p>');

        $this->assertContentDoesNotMatchFile(new BinaryFileResponse(__FILE__), $expectedFile);

        self::assertSame('<p>Old</p>', File\read($expectedFile));
    }

    private function enableUpdater(): void
    {
        DriverConfigurator::createDrivers([], Json::DEFAULT_MATCHER_PATTERNS);
        DriverConfigurator::enableOutputUpdater();
    }

    /**
     * @param non-empty-string $fileName
     *
     * @return non-empty-string
     */
    private function createExpectedFile(string $fileName, string $content): string
    {
        $expectedFile = $this->directory . '/' . $fileName;
        File\write($expectedFile, $content);

        return $expectedFile;
    }

    private function assertContentDoesNotMatchFile(Response $response, string $expectedFile): void
    {
        try {
            WebTestCase::assertResponseContentMatchesFile($response, $expectedFile);
        } catch (ExpectationFailedException $e) {
            self::assertStringContainsString($expectedFile, $e->getMessage());

            return;
        }

        self::fail('The content of the response matches the file.');
    }
}
