<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Test\Concern;

use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Speicher210\FunctionalTestBundle\Test\Concern\AssertsResponses;
use Speicher210\FunctionalTestBundle\Test\KernelTestCase;
use Speicher210\FunctionalTestBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

use const PHP_EOL;

final class AssertsResponsesTest extends TestCase
{
    use AssertsResponses;

    public function testAssertionsPassForAMatchingResponse(): void
    {
        $response = new RedirectResponse('/login');

        self::assertResponseStatusCode($response, Response::HTTP_FOUND);
        self::assertResponseHeaderSame($response, 'Location', '/login');
        self::assertResponseRedirectsToUrl($response, '/login');
    }

    public function testAssertResponseStatusCodeFailsForAnotherStatusCode(): void
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage(
            'The user is missing.' . PHP_EOL . 'Failed asserting that response code "404" matches expected "200".',
        );

        self::assertResponseStatusCode(new Response('Not Found', Response::HTTP_NOT_FOUND), Response::HTTP_OK, 'The user is missing.');
    }

    public function testAssertResponseHeaderSameFailsForAnotherValue(): void
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage(
            'The export is wrong.' . PHP_EOL . 'Failed asserting that the response has header "Content-Type" with value "text/csv".',
        );

        self::assertResponseHeaderSame(
            new Response(headers: ['Content-Type' => 'text/html']),
            'Content-Type',
            'text/csv',
            'The export is wrong.',
        );
    }

    public function testAssertResponseRedirectsToUrlFailsForAnotherUrl(): void
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('Expected redirect to "/login".' . PHP_EOL . 'Actual redirect url: "/home".');

        self::assertResponseRedirectsToUrl(new RedirectResponse('/home'), '/login');
    }

    public function testAssertResponseRedirectsToUrlFailsForAResponseThatIsNoRedirect(): void
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('Expected redirect to "/login".' . PHP_EOL . 'Actual redirect url: "".');

        self::assertResponseRedirectsToUrl(new Response(), '/login');
    }

    public function testAssertionsCanBeUsedFromAKernelTestCase(): void
    {
        $testCase = new class ('testName') extends KernelTestCase
        {
            use AssertsResponses;

            public function check(Response $response): void
            {
                self::assertResponseStatusCode($response, Response::HTTP_FOUND);
                self::assertResponseHeaderSame($response, 'Location', '/login');
                self::assertResponseRedirectsToUrl($response, '/login');
            }
        };

        $testCase->check(new RedirectResponse('/login'));

        $this->expectException(ExpectationFailedException::class);

        $testCase->check(new RedirectResponse('/home'));
    }

    public function testAssertionsAreIncludedInWebTestCase(): void
    {
        $testCase = new class ('testName') extends WebTestCase
        {
            public function checkRedirect(Response $response): void
            {
                self::assertResponseRedirectsToUrl($response, '/login');
            }
        };

        $response = new RedirectResponse('/login');

        WebTestCase::assertResponseStatusCode($response, Response::HTTP_FOUND);
        WebTestCase::assertResponseHeaderSame($response, 'Location', '/login');
        $testCase->checkRedirect($response);

        $this->expectException(ExpectationFailedException::class);

        $testCase->checkRedirect(new RedirectResponse('/home'));
    }
}
