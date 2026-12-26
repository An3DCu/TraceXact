<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use Closure;
use PDO;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\FakeStripe;
use TraceXact\Tests\Support\Http;
use TraceXact\Tests\Unit\AddressRulesTest;

/**
 * This class checks a cart out in its tests. The mock takes the payments unless a test sets the
 * fake Stripe.
 */
abstract class PaymentTestCase extends RouteTestCase
{
    protected const COASTER = '01a27b6f-ed01-7e3b-b15b-842ca7b32ff6';
    protected const PLAQUE = '01a27b6f-ed10-7399-ba7d-340329c2d7a1';

    protected string $token;
    protected ?FakeStripe $stripe = null;

    protected function setUp(): void
    {
        parent::setUp();
        self::db()->exec('DELETE FROM handled_events');
        $this->token = $this->tokenFor('customer');
    }

    protected function send(
        string $method,
        string $uri,
        array $headers = [],
        string $body = '',
        array $cookies = [],
        string $address = Http::ADDRESS,
    ): Answer {
        return Http::send(
            $method,
            $uri,
            $headers,
            $body,
            static fn(): PDO => self::db(),
            clock: $this->clock,
            cookies: $cookies,
            address: $address,
            payments: $this->stripe === null ? null : FakeStripe::settings(),
            stripeHttp: $this->stripe,
        );
    }

    protected function addLine(string $text = 'Happy 30', int $quantity = 1, string $item = self::COASTER): void
    {
        $answer = $this->asAccount(
            'POST',
            '/api/cart/lines',
            $this->token,
            ['item_id' => $item, 'text' => $text, 'quantity' => $quantity],
        );
        self::assertSame(200, $answer->status);
    }

    /**
     * @param array<string, mixed> $more
     */
    protected function checkOut(array $more = []): Answer
    {
        return $this->asAccount('POST', '/api/checkout', $this->token, $more + AddressRulesTest::ADDRESS);
    }

    /**
     * This method moves the clock and signs the customer in again. An access token lasts 15
     * minutes.
     */
    protected function wait(float $seconds): void
    {
        $this->clock->advance($seconds);
        $email = self::column('SELECT email FROM users ORDER BY id LIMIT 1')[0];
        $this->token = self::accessToken(
            $this->post('/api/auth/login', ['email' => $email, 'password' => 'correct horse']),
        );
    }

    /**
     * This method checks out and gives the id at the end of the payment page's address.
     */
    protected function session(): string
    {
        $answer = $this->checkOut();
        self::assertSame(201, $answer->status);
        $url = $answer->json()['payment_url'] ?? null;
        self::assertIsString($url);

        return basename($url);
    }

    /**
     * @return list<array{string, int}> It holds each cart line's text and quantity.
     */
    protected function cart(): array
    {
        $lines = $this->asAccount('GET', '/api/cart', $this->token)->json()['lines'] ?? null;
        self::assertIsArray($lines);
        $read = [];

        foreach ($lines as $line) {
            self::assertIsArray($line);
            self::assertIsString($line['text']);
            self::assertIsInt($line['quantity']);
            $read[] = [$line['text'], $line['quantity']];
        }

        return $read;
    }

    /**
     * This method sends a request and gives what the API wrote to its log meanwhile.
     *
     * @param Closure(): Answer $send
     */
    protected static function logged(Closure $send, int $status): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'log');
        $previous = (string) ini_get('error_log');
        ini_set('error_log', $file);

        try {
            self::assertSame($status, $send()->status);

            return (string) file_get_contents($file);
        } finally {
            ini_set('error_log', $previous);
            unlink($file);
        }
    }

    /**
     * @return list<mixed> It holds the orders' statuses from the first to the last.
     */
    protected static function statuses(): array
    {
        return self::column('SELECT status FROM orders ORDER BY id');
    }
}
