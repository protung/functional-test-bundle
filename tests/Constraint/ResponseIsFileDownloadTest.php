<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Constraint;

use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Speicher210\FunctionalTestBundle\Constraint\ResponseIsFileDownload;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

final class ResponseIsFileDownloadTest extends TestCase
{
    /**
     * @return Generator<string, array{string, string, string}>
     */
    public static function dataProviderTestMatchesTheDispositionAndTheFileName(): Generator
    {
        yield 'unquoted name' => ['attachment; filename=invoice.pdf', 'invoice.pdf', HeaderUtils::DISPOSITION_ATTACHMENT];
        yield 'quoted name' => ['attachment; filename="My invoice.pdf"', 'My invoice.pdf', HeaderUtils::DISPOSITION_ATTACHMENT];

        yield 'extended name' => [
            "attachment; filename=Datenloschbericht.pdf; filename*=utf-8''Datenl%C3%B6schbericht.pdf",
            'Datenlöschbericht.pdf',
            HeaderUtils::DISPOSITION_ATTACHMENT,
        ];

        yield 'extended name before the fallback' => [
            "attachment; filename*=UTF-8''Datenl%C3%B6schbericht.pdf; filename=Datenloschbericht.pdf",
            'Datenlöschbericht.pdf',
            HeaderUtils::DISPOSITION_ATTACHMENT,
        ];

        yield 'inline' => ['inline; filename=preview.pdf', 'preview.pdf', HeaderUtils::DISPOSITION_INLINE];
        yield 'other case' => ['Attachment; FileName=invoice.pdf', 'invoice.pdf', 'ATTACHMENT'];
    }

    #[DataProvider('dataProviderTestMatchesTheDispositionAndTheFileName')]
    public function testMatchesTheDispositionAndTheFileName(string $header, string $expectedFileName, string $expectedDisposition): void
    {
        $response = new Response(headers: ['Content-Disposition' => $header]);

        self::assertTrue(new ResponseIsFileDownload($expectedFileName, $expectedDisposition)->evaluate($response, '', true));
    }

    /**
     * @return Generator<string, array{array<string, string>, string, string, string}>
     */
    public static function dataProviderTestFailsWithTheActualDispositionAndFileName(): Generator
    {
        yield 'other name' => [
            ['Content-Disposition' => 'attachment; filename=other.pdf'],
            'invoice.pdf',
            HeaderUtils::DISPOSITION_ATTACHMENT,
            <<<'TEXT'
            Failed asserting that the response has the disposition "attachment" and the file name "invoice.pdf".
            Content-Disposition: attachment; filename=other.pdf (disposition "attachment", file name "other.pdf")
            TEXT,
        ];

        yield 'fallback name instead of the extended one' => [
            ['Content-Disposition' => "attachment; filename=Datenloschbericht.pdf; filename*=utf-8''Datenl%C3%B6schbericht.pdf"],
            'Datenloschbericht.pdf',
            HeaderUtils::DISPOSITION_ATTACHMENT,
            <<<'TEXT'
            Failed asserting that the response has the disposition "attachment" and the file name "Datenloschbericht.pdf".
            Content-Disposition: attachment; filename=Datenloschbericht.pdf; filename*=utf-8''Datenl%C3%B6schbericht.pdf (disposition "attachment", file name "Datenlöschbericht.pdf")
            TEXT,
        ];

        yield 'inline instead of attachment' => [
            ['Content-Disposition' => 'inline; filename=invoice.pdf'],
            'invoice.pdf',
            HeaderUtils::DISPOSITION_ATTACHMENT,
            <<<'TEXT'
            Failed asserting that the response has the disposition "attachment" and the file name "invoice.pdf".
            Content-Disposition: inline; filename=invoice.pdf (disposition "inline", file name "invoice.pdf")
            TEXT,
        ];

        yield 'no file name' => [
            ['Content-Disposition' => 'attachment'],
            'invoice.pdf',
            HeaderUtils::DISPOSITION_ATTACHMENT,
            <<<'TEXT'
            Failed asserting that the response has the disposition "attachment" and the file name "invoice.pdf".
            Content-Disposition: attachment (disposition "attachment", no file name)
            TEXT,
        ];

        yield 'no disposition' => [
            ['Content-Disposition' => 'filename=invoice.pdf'],
            'invoice.pdf',
            HeaderUtils::DISPOSITION_ATTACHMENT,
            <<<'TEXT'
            Failed asserting that the response has the disposition "attachment" and the file name "invoice.pdf".
            Content-Disposition: filename=invoice.pdf (no disposition, file name "invoice.pdf")
            TEXT,
        ];

        yield 'no header' => [
            [],
            'invoice.pdf',
            HeaderUtils::DISPOSITION_ATTACHMENT,
            <<<'TEXT'
            Failed asserting that the response has the disposition "attachment" and the file name "invoice.pdf".
            The response has no Content-Disposition header.
            TEXT,
        ];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('dataProviderTestFailsWithTheActualDispositionAndFileName')]
    public function testFailsWithTheActualDispositionAndFileName(
        array $headers,
        string $expectedFileName,
        string $expectedDisposition,
        string $expectedMessage,
    ): void {
        $response = new Response(headers: $headers);

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage($expectedMessage);

        new ResponseIsFileDownload($expectedFileName, $expectedDisposition)->evaluate($response);
    }
}
