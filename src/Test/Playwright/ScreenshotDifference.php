<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle\Test\Playwright;

use Imagick;
use Psl\File;
use Psl\Filesystem;
use Psl\Iter;
use Psl\Math;
use Psl\Str;
use Psl\Vec;

use function extension_loaded;

/**
 * Puts the difference of two screenshots into words, for where nobody can look at the pictures, like in the log of a CI job.
 *
 * @internal
 */
final class ScreenshotDifference
{
    /**
     * Different pixels that are at most this far apart belong to the same area.
     */
    private const int DISTANCE = 8;

    private const int MAX_AREAS = 10;

    /**
     * Lists the largest areas marked as different in the picture that Playwright keeps of a difference.
     *
     * It needs the Imagick extension and is empty without it.
     *
     * @param non-empty-string $diffFile
     */
    public static function describe(string $diffFile): string
    {
        if (! extension_loaded('imagick') || ! Filesystem\is_file($diffFile)) {
            return '';
        }

        $diff = new Imagick();
        $diff->readImageBlob(File\read($diffFile));

        $areas = self::areas($diff);
        if ($areas === []) {
            return '';
        }

        $largestAreas = Vec\take(
            Vec\sort(
                $areas,
                static fn (array $a, array $b): int => [$b['pixels'], $a['top'], $a['left']] <=> [$a['pixels'], $b['top'], $b['left']],
            ),
            self::MAX_AREAS,
        );

        $description = "\nDifferent areas, the largest first:";
        foreach ($largestAreas as $area) {
            $description .= Str\format(
                "\n  x %d to %d, y %d to %d: %d px",
                $area['left'],
                $area['right'],
                $area['top'],
                $area['bottom'],
                $area['pixels'],
            );
        }

        $hidden = Iter\count($areas) - Iter\count($largestAreas);

        return $hidden > 0 ? $description . Str\format("\n  and %d more", $hidden) : $description;
    }

    /**
     * @return list<array{left: int, right: int, top: int, bottom: int, pixels: int}>
     */
    private static function areas(Imagick $diff): array
    {
        $finished = [];
        $open     = [];
        $width    = $diff->getImageWidth();

        for ($y = 0; $y < $diff->getImageHeight(); $y++) {
            // Only the areas close to this row can still grow, and a long page that has shifted has thousands of others.
            foreach ($open as $index => $area) {
                if ($y <= $area['bottom'] + self::DISTANCE) {
                    continue;
                }

                $finished[] = $area;
                unset($open[$index]);
            }

            // Row by row: the pixels of a long page would not fit into the memory at once.
            $row = $diff->exportImagePixels(0, $y, $width, 1, 'RGB', Imagick::PIXEL_CHAR);

            for ($x = 0; $x < $width; $x++) {
                // Playwright marks a different pixel in pure red, and one it ignores as anti-aliasing in yellow.
                if ($row[$x * 3] !== 255 || $row[$x * 3 + 1] !== 0 || $row[$x * 3 + 2] !== 0) {
                    continue;
                }

                foreach ($open as $index => $area) {
                    if ($x < $area['left'] - self::DISTANCE || $x > $area['right'] + self::DISTANCE) {
                        continue;
                    }

                    $open[$index] = [
                        'left' => Math\minva($area['left'], $x),
                        'right' => Math\maxva($area['right'], $x),
                        'top' => $area['top'],
                        'bottom' => $y,
                        'pixels' => $area['pixels'] + 1,
                    ];

                    continue 2;
                }

                $open[] = ['left' => $x, 'right' => $x, 'top' => $y, 'bottom' => $y, 'pixels' => 1];
            }
        }

        return [...$finished, ...Vec\values($open)];
    }
}
