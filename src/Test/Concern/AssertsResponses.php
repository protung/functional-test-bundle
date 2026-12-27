<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Test\Concern;

use PHPUnit\Framework\TestCase;
use Psl\Str;
use Speicher210\FunctionalTestBundle\Constraint\ResponseHeaderSame;
use Speicher210\FunctionalTestBundle\Constraint\ResponseStatusCodeSame;
use Symfony\Component\HttpFoundation\Response;

use const PHP_EOL;

/**
 * Asserts the status code, a header or the redirect of a response, in any test case that has one.
 *
 * Test cases that extend Symfony's own WebTestCase can't use it: that one has an assertResponseHeaderSame() with another signature.
 *
 * @phpstan-require-extends TestCase
 */
trait AssertsResponses
{
    public static function assertResponseStatusCode(Response $response, int $expectedCode, string $message = ''): void
    {
        static::assertThat($response, new ResponseStatusCodeSame($expectedCode), $message);
    }

    public static function assertResponseHeaderSame(
        Response $response,
        string $headerName,
        string $expectedValue,
        string $message = '',
    ): void {
        static::assertThat($response, new ResponseHeaderSame($headerName, $expectedValue), $message);
    }

    protected static function assertResponseRedirectsToUrl(Response $response, string $expectedRedirectUrl): void
    {
        self::assertTrue(
            $response->isRedirect($expectedRedirectUrl),
            Str\format(
                'Expected redirect to "%s".' . PHP_EOL . 'Actual redirect url: "%s".',
                $expectedRedirectUrl,
                $response->headers->get('Location') ?? '',
            ),
        );
    }
}
