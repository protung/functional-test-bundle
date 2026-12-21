<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Constraint;

use PHPUnit\Framework\Constraint\Constraint;
use Psl\Str;
use Psl\Type;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

use function count;
use function rawurldecode;

/**
 * Compares the disposition and the file name of the Content-Disposition header, not the header itself,
 * so that a quoted name or one in the "filename*" parameter is the name the browser saves the file with.
 */
final class ResponseIsFileDownload extends Constraint
{
    public function __construct(
        private readonly string $expectedFileName,
        private readonly string $expectedDisposition = HeaderUtils::DISPOSITION_ATTACHMENT,
    ) {
    }

    public function toString(): string
    {
        return Str\format(
            'has the disposition "%s" and the file name "%s"',
            $this->expectedDisposition,
            $this->expectedFileName,
        );
    }

    /**
     * @psalm-assert-if-true Response $other
     */
    protected function matches(mixed $other): bool
    {
        if (! $other instanceof Response) {
            return false;
        }

        $header = $other->headers->get('Content-Disposition');
        if ($header === null) {
            return false;
        }

        [$disposition, $fileName] = self::parse($header);

        return $disposition === Str\lowercase($this->expectedDisposition) && $fileName === $this->expectedFileName;
    }

    protected function failureDescription(mixed $other): string
    {
        if ($other instanceof Response) {
            return 'the response ' . $this->toString();
        }

        return parent::failureDescription($other);
    }

    protected function additionalFailureDescription(mixed $other): string
    {
        if (! $other instanceof Response) {
            return parent::additionalFailureDescription($other);
        }

        $header = $other->headers->get('Content-Disposition');
        if ($header === null) {
            return 'The response has no Content-Disposition header.';
        }

        [$disposition, $fileName] = self::parse($header);

        return Str\format(
            'Content-Disposition: %s (%s, %s)',
            $header,
            $disposition === null ? 'no disposition' : Str\format('disposition "%s"', $disposition),
            $fileName === null ? 'no file name' : Str\format('file name "%s"', $fileName),
        );
    }

    /**
     * @return array{string|null, string|null} The disposition and the file name.
     */
    private static function parse(string $header): array
    {
        $parts = Type\vec(Type\vec(Type\string()))->coerce(HeaderUtils::split($header, ';='));

        $disposition = isset($parts[0]) && count($parts[0]) === 1 ? Str\lowercase($parts[0][0]) : null;
        $parameters  = HeaderUtils::combine($parts);

        // RFC 6266: a recipient uses "filename*" when it understands it, so it wins over the ASCII fallback in "filename".
        $extendedFileName = $parameters['filename*'] ?? null;
        if (Type\string()->matches($extendedFileName)) {
            $extendedFileNameParts = Str\split($extendedFileName, "'", 3);
            if (count($extendedFileNameParts) === 3 && Str\lowercase($extendedFileNameParts[0]) === 'utf-8') {
                return [$disposition, rawurldecode($extendedFileNameParts[2])];
            }
        }

        $fileName = $parameters['filename'] ?? null;

        return [$disposition, Type\string()->matches($fileName) ? $fileName : null];
    }
}
