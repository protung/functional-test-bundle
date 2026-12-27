<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Test;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Psl\File;
use Psl\Filesystem;
use Psl\SecureRandom;
use Speicher210\FunctionalTestBundle\SnapshotUpdater\DriverConfigurator;
use Speicher210\FunctionalTestBundle\Test\RestControllerWebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

use function sys_get_temp_dir;
use function urldecode;

final class RestControllerWebTestCaseTest extends TestCase
{
    /** @var non-empty-string */
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/rest-controller-web-test-case-' . SecureRandom\string(8);

        Filesystem\create_directory($this->directory . '/Expected');
    }

    #[Override]
    protected function tearDown(): void
    {
        DriverConfigurator::disableOutputUpdater();

        Filesystem\delete_directory($this->directory, recursive: true);
    }

    /**
     * @return array<mixed>
     */
    public static function dataProviderTestAssertRestGetPathWithCustomQueryParams(): array
    {
        return [
            ['/test/path', [], '/test/path', null],
            ['/test/path?param=1', [], '/test/path', 'param=1'],
            ['/test/path', ['param' => '1'], '/test/path', 'param=1'],
            ['/test/path?param=1', ['param' => 'override'], '/test/path', 'param=override'],
            ['/test/path?param=1', ['param2' => '2'], '/test/path', 'param=1&param2=2'],
            [
                '/test/path?a[b][c]=1&a[b][d]=2',
                [
                    'a' => [
                        'b' => ['d' => '3'],
                    ],
                ],
                '/test/path',
                'a[b][c]=1&a[b][d]=3',
            ],
            [
                '/test/path?a[b][c]=1&a[b][d]=2',
                [
                    'a' => [
                        'b' => ['d' => '3'],
                        'e' => '5',
                    ],
                    'f' => '4',
                ],
                '/test/path',
                'a[b][c]=1&a[b][d]=3&a[e]=5&f=4',
            ],
            [
                '/test/path?a[b][c]=1&a[b][d]=2&a[e]=5&f=4',
                [
                    'a' => [
                        'b' => ['d' => '3'],
                    ],
                ],
                '/test/path',
                'a[b][c]=1&a[b][d]=3&a[e]=5&f=4',
            ],
        ];
    }

    /**
     * @param array<mixed> $queryParams
     */
    #[DataProvider('dataProviderTestAssertRestGetPathWithCustomQueryParams')]
    public function testAssertRestGetPathWithCustomQueryParams(
        string $path,
        array $queryParams,
        string $expectedPathInfo,
        string|null $expectedQueryString,
    ): void {
        $testClass = new class ('testAssertRestGetPath') extends RestControllerWebTestCase
        {
            /**
             * @param array<mixed> $queryParams
             */
            public function testAssertRestGetPath(string $path, array $queryParams = []): KernelBrowser
            {
                return $this->assertRestGetPath($path, $queryParams);
            }

            protected function assertRestRequest(
                Request $request,
                int $expectedStatusCode = Response::HTTP_OK,
            ): KernelBrowser {
                $client = $this->createMock(KernelBrowser::class);
                $client->method('getRequest')->willReturn($request);

                return $client;
            }
        };

        $client = $testClass->testAssertRestGetPath($path, $queryParams);
        self::assertSame($expectedPathInfo, $client->getRequest()->getPathInfo());
        $requestQueryString = $client->getRequest()->getQueryString();
        self::assertSame(
            $expectedQueryString,
            $requestQueryString !== null ? urldecode($requestQueryString) : null,
        );
    }

    public function testTheUpdaterWritesTheExpectedFileOfARestRequest(): void
    {
        $expectedFile = $this->createExpectedFile('{"id": 1}');

        $this->expectException(ExpectationFailedException::class);

        try {
            $this->requestUser(new Response('{"id":2}', headers: ['Content-Type' => 'application/json']));
        } finally {
            self::assertSame("{\n  \"id\": 2\n}", File\read($expectedFile));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideNewExpectedFiles(): iterable
    {
        yield 'object' => ['{"id":2,"createdAt":"2026-12-27"}', "{\n  \"id\": 2,\n  \"createdAt\": \"@string@\"\n}"];
        yield 'empty list' => ['[]', '[]'];
    }

    #[DataProvider('provideNewExpectedFiles')]
    public function testTheUpdaterCreatesAMissingExpectedFileOfARestRequest(string $content, string $expectedFileContent): void
    {
        DriverConfigurator::createDrivers(['createdAt' => '@string@'], []);
        DriverConfigurator::enableOutputUpdater();
        $response = new Response($content, headers: ['Content-Type' => 'application/json']);

        try {
            $this->requestUser($response);
            self::fail('A response without an expected file has to be empty.');
        } catch (ExpectationFailedException) {
            self::assertSame($expectedFileContent, File\read($this->directory . '/Expected/testName-1.json'));
        }

        $this->requestUser($response);
    }

    /**
     * @return iterable<string, array{Response}>
     */
    public static function provideResponsesWithoutANewExpectedFile(): iterable
    {
        yield 'other status code' => [new Response('{"id":2}', Response::HTTP_CREATED, ['Content-Type' => 'application/json'])];
        yield 'other content type' => [new Response('{"id":2}', headers: ['Content-Type' => 'application/ld+json'])];
        yield 'invalid JSON' => [new Response('<h1>Error</h1>', headers: ['Content-Type' => 'application/json'])];
    }

    #[DataProvider('provideResponsesWithoutANewExpectedFile')]
    public function testTheUpdaterDoesNotCreateAnExpectedFileFromAnUnexpectedResponse(Response $response): void
    {
        DriverConfigurator::createDrivers([], []);
        DriverConfigurator::enableOutputUpdater();

        $this->expectException(ExpectationFailedException::class);

        try {
            $this->requestUser($response);
        } finally {
            self::assertFileDoesNotExist($this->directory . '/Expected/testName-1.json');
        }
    }

    public function testTheUpdaterDoesNotCreateAnExpectedFileForAnEmptyResponse(): void
    {
        DriverConfigurator::createDrivers([], []);
        DriverConfigurator::enableOutputUpdater();

        $this->requestUser(new Response());

        self::assertFileDoesNotExist($this->directory . '/Expected/testName-1.json');
    }

    public function testAMissingExpectedFileIsNotCreatedWithoutTheUpdater(): void
    {
        $this->expectException(ExpectationFailedException::class);

        try {
            $this->requestUser(new Response('{"id":2}', headers: ['Content-Type' => 'application/json']));
        } finally {
            self::assertFileDoesNotExist($this->directory . '/Expected/testName-1.json');
        }
    }

    public function testTheUpdaterKeepsTheExpectedFileForAnotherContentType(): void
    {
        $expectedFile = $this->createExpectedFile('{"id": 1}');

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('Failed asserting that the response has header "Content-Type" with value "application/json".');

        try {
            $this->requestUser(new Response('{"id":2}', headers: ['Content-Type' => 'application/ld+json']));
        } finally {
            self::assertSame('{"id": 1}', File\read($expectedFile));
        }
    }

    public function testTheUpdaterKeepsTheExpectedFileWhenAnErrorDiffersFromItsFixedBody(): void
    {
        $expectedFile = $this->createExpectedFile('{"id": 1}');

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('No access');

        try {
            $this->requestUser(
                new Response('{"id":1}', headers: ['Content-Type' => 'application/json']),
                new Response('{"title":"No access"}', Response::HTTP_FORBIDDEN, ['Content-Type' => 'application/problem+json']),
            );
        } finally {
            self::assertSame('{"id": 1}', File\read($expectedFile));
        }
    }

    /**
     * @return non-empty-string
     */
    private function createExpectedFile(string $content): string
    {
        DriverConfigurator::createDrivers([], []);
        DriverConfigurator::enableOutputUpdater();

        $expectedFile = $this->directory . '/Expected/testName-1.json';
        File\write($expectedFile, $content);

        return $expectedFile;
    }

    private function requestUser(Response $response, Response|null $forbiddenResponse = null): void
    {
        $testCase = new class ('testName') extends RestControllerWebTestCase
        {
            public static string $directory = '';

            public static KernelBrowser $client;

            public function testName(): void
            {
                $this->assertRestGetPath('/users/1');
            }

            public function checkForbidden(): void
            {
                $this->assertRestRequestReturns403('/users/1', Request::METHOD_GET);
            }

            #[Override]
            protected function getClient(): KernelBrowser
            {
                return self::$client;
            }

            #[Override]
            protected function getTestDirectory(): string
            {
                return self::$directory;
            }

            #[Override]
            protected function clearObjectManager(): void
            {
            }
        };

        $testCase::$directory = $this->directory;

        $testCase::$client = $this->createClient($response);
        $testCase->testName();

        if ($forbiddenResponse === null) {
            return;
        }

        $testCase::$client = $this->createClient($forbiddenResponse);
        $testCase->checkForbidden();
    }

    private function createClient(Response $response): KernelBrowser
    {
        $kernel = self::createStub(KernelInterface::class);
        $kernel->method('handle')->willReturn($response);

        return new KernelBrowser($kernel);
    }
}
