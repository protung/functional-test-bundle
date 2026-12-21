<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Test;

use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Psl\File;
use Psl\Filesystem;
use Speicher210\FunctionalTestBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\KernelInterface;

final class WebTestCaseTest extends TestCase
{
    public function testGetCurrentExpectedResponseContentFile(): void
    {
        $testClass = new class ('testName') extends WebTestCase
        {
            /**
             * @param non-empty-string $type
             *
             * @return non-empty-string
             *
             * @phpstan-impure
             */
            public function testGetExpectedResponseContentFile(string $type): string
            {
                return $this->getExpectedResponseContentFile($type);
            }
        };

        self::assertStringEndsWith(
            '/Expected/testName-1.type',
            $testClass->getCurrentExpectedResponseContentFile('type'),
        );

        $testClass->testGetExpectedResponseContentFile('type');
        self::assertStringEndsWith(
            '/Expected/testName-1.type',
            $testClass->getCurrentExpectedResponseContentFile('type'),
        );

        $testClass->testGetExpectedResponseContentFile('type');
        self::assertStringEndsWith(
            '/Expected/testName-2.type',
            $testClass->getCurrentExpectedResponseContentFile('type'),
        );
    }

    public function testAssertResponseIsFileDownloadReturnsTheContentOfAFileDeletedAfterSending(): void
    {
        $file = Filesystem\create_temporary_file();
        File\write($file, 'pdf content', File\WriteMode::Truncate);

        $response = new BinaryFileResponse($file, headers: ['Content-Type' => 'application/pdf']);
        $response->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'Datenlöschbericht 1.pdf', 'Datenloschbericht 1.pdf');
        $response->deleteFileAfterSend();

        $content = WebTestCase::assertResponseIsFileDownload($this->request($response), 'Datenlöschbericht 1.pdf', 'application/pdf');

        self::assertSame('pdf content', $content);
        self::assertFileDoesNotExist($file);
    }

    public function testAssertResponseIsFileDownloadReturnsTheContentOfAStreamedResponse(): void
    {
        $response = new StreamedResponse(
            static function (): void {
                echo "id,name\n";
                echo "1,Jane\n";
            },
            headers: ['Content-Disposition' => 'attachment; filename=customers.csv'],
        );

        $content = WebTestCase::assertResponseIsFileDownload($this->request($response), 'customers.csv');

        self::assertSame("id,name\n1,Jane\n", $content);
    }

    public function testAssertResponseIsFileDownloadReturnsTheContentOfAResponse(): void
    {
        $response = new Response('preview content', headers: ['Content-Disposition' => 'inline; filename=preview.txt']);

        $content = WebTestCase::assertResponseIsFileDownload(
            $this->request($response),
            'preview.txt',
            expectedDisposition: HeaderUtils::DISPOSITION_INLINE,
        );

        self::assertSame('preview content', $content);
    }

    public function testAssertResponseIsFileDownloadFailsForAFailedDownload(): void
    {
        $client = $this->request(new Response('Not Found', Response::HTTP_NOT_FOUND));

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('Failed asserting that response code "404" matches expected "200".');

        WebTestCase::assertResponseIsFileDownload($client, 'invoice.pdf');
    }

    public function testAssertResponseIsFileDownloadFailsForAnotherContentType(): void
    {
        $client = $this->request(
            new Response('pdf content', headers: [
                'Content-Disposition' => 'attachment; filename=invoice.pdf',
                'Content-Type' => 'application/octet-stream',
            ]),
        );

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('Failed asserting that the response has header "Content-Type" with value "application/pdf".');

        WebTestCase::assertResponseIsFileDownload($client, 'invoice.pdf', 'application/pdf');
    }

    private function request(Response $response): KernelBrowser
    {
        $kernel = self::createStub(KernelInterface::class);
        $kernel->method('handle')->willReturn($response);

        $client = new KernelBrowser($kernel);
        $client->request(Request::METHOD_GET, '/download');

        return $client;
    }
}
