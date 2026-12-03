<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\Http\RequestBody;
use TraceXact\Security\Gate;

final class RequestBodyTest extends TestCase
{
    private string $file = '';

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'body');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testABodyOfExactly8KiBIsRead(): void
    {
        file_put_contents($this->file, str_repeat('a', 8192));

        self::assertSame(8192, strlen((string) RequestBody::read($this->file, Gate::BODY_LIMIT)));
    }

    public function testABodyOneByteOverIsRefused(): void
    {
        file_put_contents($this->file, str_repeat('a', 8193));

        self::assertNull(RequestBody::read($this->file, Gate::BODY_LIMIT));
    }

    public function testAnEmptyBodyIsAnEmptyString(): void
    {
        self::assertSame('', RequestBody::read($this->file, Gate::BODY_LIMIT));
    }

    public function testAHugeBodyIsRefusedWithoutReadingItAll(): void
    {
        file_put_contents($this->file, str_repeat('a', 5_000_000));
        $before = memory_get_usage();

        self::assertNull(RequestBody::read($this->file, Gate::BODY_LIMIT));
        self::assertLessThan(1_000_000, memory_get_usage() - $before);
    }
}
