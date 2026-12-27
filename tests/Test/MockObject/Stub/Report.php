<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Tests\Test\MockObject\Stub;

abstract class Report
{
    public function __construct(private string $title)
    {
    }

    abstract public function render(): string;

    public function title(): string
    {
        return $this->title;
    }
}
