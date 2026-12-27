<?php

declare(strict_types=1);

namespace Speicher210\FunctionalTestBundle;

use Coduo\PHPMatcher\Backtrace\VoidBacktrace;
use Coduo\PHPMatcher\Factory\MatcherFactory;
use Coduo\PHPMatcher\Lexer;
use Coduo\PHPMatcher\Matcher;
use Coduo\PHPMatcher\Matcher\TextMatcher;
use Coduo\PHPMatcher\Parser;

final class CoduoMatcherFactory
{
    private static Matcher|null $matcher = null;

    private static TextMatcher|null $textMatcher = null;

    private function __construct()
    {
    }

    public static function getMatcher(): Matcher
    {
        if (self::$matcher === null) {
            self::$matcher = (new MatcherFactory())->createMatcher(new VoidBacktrace());
        }

        return self::$matcher;
    }

    /**
     * Unlike the matcher of getMatcher(), this one gives a meaning only to patterns, and not to JSON, XML, "||" or "expr()".
     */
    public static function getTextMatcher(): TextMatcher
    {
        if (self::$textMatcher === null) {
            $backtrace = new VoidBacktrace();

            self::$textMatcher = new TextMatcher($backtrace, new Parser(new Lexer(), new Parser\ExpanderInitializer($backtrace)));
        }

        return self::$textMatcher;
    }
}
