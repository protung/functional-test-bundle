<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Test\MockObject;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Speicher210\FunctionalTestBundle\Test\MockObject\AbstractClass;
use Speicher210\FunctionalTestBundle\Tests\Test\MockObject\Stub\PdfReport;

#[AllowMockObjectsWithoutExpectations]
final class AbstractClassTest extends TestCase
{
    use AbstractClass;

    public function testSetsAPrivatePropertyOfAParentClass(): void
    {
        $report = $this->createMockForAbstractClass(PdfReport::class, mockedProperties: ['title' => 'Sales']);

        self::assertSame('Sales', $report->title());
    }

    public function testFailsWithTheMockedClassForAnUnknownProperty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Property "author" does not exist on object "' . PdfReport::class . '" or parent classes.');

        $this->createMockForAbstractClass(PdfReport::class, mockedProperties: ['author' => 'Jane']);
    }
}
