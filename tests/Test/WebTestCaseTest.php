<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Test;

use PHPUnit\Framework\TestCase;
use Speicher210\FunctionalTestBundle\Test\WebTestCase;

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
}
