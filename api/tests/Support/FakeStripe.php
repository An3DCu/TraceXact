<?php

declare(strict_types=1);

namespace TraceXact\Tests\Support;

use Closure;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Stripe\Util\ApiVersion;
use TraceXact\Config\PaymentSettings;

/**
 * This class stands in for Stripe's API. No request leaves the test. It also signs events the way
 * Stripe does.
 */
final class FakeStripe implements ClientInterface
{
    /** @var list<array{method: string, path: string, headers: list<string>, params: array<mixed>}> */
    public array $requests = [];

    /** This is the error Stripe answers with. Null means it takes the request. */
    public ?string $error = null;

    public bool $isDown = false;

    /** This runs once while the next request is on its way. */
    public ?Closure $meanwhile = null;

    private int $sessions = 0;

    public static function settings(): PaymentSettings
    {
        return PaymentSettings::stripe('sk_test_' . 'fake', self::secret());
    }

    /**
     * @param string $method
     * @param string $absUrl
     * @param array<mixed> $headers
     * @param array<mixed> $params
     * @param bool $hasFile
     * @param string $apiMode
     * @param ?int $maxNetworkRetries
     * @return array{string, int, array<string, string>}
     */
    public function request(
        $method,
        $absUrl,
        $headers,
        $params,
        $hasFile,
        $apiMode = 'v1',
        $maxNetworkRetries = null,
    ): array {
        $path = (string) parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = [
            'method' => $method,
            'path' => $path,
            'headers' => array_values(array_filter($headers, is_string(...))),
            'params' => $params,
        ];

        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;
        $meanwhile?->__invoke();

        if ($this->isDown) {
            throw new ApiConnectionException('Could not connect to Stripe.');
        }

        if ($this->error !== null) {
            return [json_encode(['error' => ['message' => $this->error]], JSON_THROW_ON_ERROR), 401, []];
        }

        $id = str_ends_with($path, '/expire') ? explode('/', $path)[4] : 'cs_test_' . ++$this->sessions;

        return [json_encode([
            'id' => $id,
            'object' => 'checkout.session',
            'url' => "https://checkout.stripe.com/c/pay/{$id}",
        ], JSON_THROW_ON_ERROR), 200, []];
    }

    /**
     * This method builds an event about a session in the shape of the version the library pins.
     *
     * @param array<string, mixed> $session
     */
    public static function event(string $type, array $session, string $id = 'evt_1'): string
    {
        return json_encode([
            'id' => $id,
            'object' => 'event',
            'api_version' => ApiVersion::CURRENT,
            'type' => $type,
            'data' => ['object' => $session + ['object' => 'checkout.session', 'currency' => 'eur']],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * The library checks the time against PHP's own clock.
     */
    public static function sign(string $body, int $age = 0): string
    {
        $time = time() - $age;

        return "t={$time},v1=" . hash_hmac('sha256', "{$time}.{$body}", self::secret());
    }

    private static function secret(): string
    {
        return 'whsec_' . 'fake';
    }
}
