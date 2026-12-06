<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The image copies php/tracexact.ini into PHP's settings. The tests run outside the image.
 */
final class PhpSettingsTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function settings(): array
    {
        $settings = parse_ini_file(dirname(__DIR__, 2) . '/php/tracexact.ini', false, INI_SCANNER_RAW);
        self::assertIsArray($settings);

        return $settings;
    }

    public function testThePhpVersionStaysOutOfEveryAnswer(): void
    {
        self::assertSame('Off', self::settings()['expose_php']);
    }

    public function testAnAnswerWithoutABodySendsNoType(): void
    {
        self::assertSame('', self::settings()['default_mimetype']);
    }
}
