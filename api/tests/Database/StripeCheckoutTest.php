<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use ReflectionProperty;
use Stripe\ApiRequestor;
use Stripe\HttpClient\CurlClient;
use TraceXact\Payments\StripeProvider;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\FakeStripe;

final class StripeCheckoutTest extends PaymentTestCase
{
    private FakeStripe $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new FakeStripe();
        $this->stripe = $this->api;
        $this->addLine('Happy 30', 2);
    }

    public function testStripeGetsTheOrderInEurAndNothingAboutTheCustomer(): void
    {
        $answer = $this->checkOut();

        self::assertSame('https://checkout.stripe.com/c/pay/cs_test_1', $answer->json()['payment_url']);
        self::assertCount(1, $this->api->requests);
        $request = $this->api->requests[0];
        self::assertSame(['post', '/v1/checkout/sessions'], [$request['method'], $request['path']]);
        self::assertSame([
            'mode' => 'payment',
            'client_reference_id' => $answer->json()['order_id'],
            'line_items' => [
                ['quantity' => 2, 'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => 1200,
                    'product_data' => ['name' => 'Coaster', 'description' => 'Happy 30'],
                ]],
                ['quantity' => 1, 'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => 500,
                    'product_data' => ['name' => 'Delivery'],
                ]],
            ],
            'success_url' => 'http://localhost:8080/thanks',
            'cancel_url' => 'http://localhost:8080/cart',
            // This is 2030-01-01 12:31:00.
            'expires_at' => 1893501060,
        ], $request['params']);
        self::assertSame(['cs_test_1'], self::column('SELECT session_id FROM orders'));
        self::assertSame(['2030-01-01 12:31:00.000'], self::column('SELECT expires_at FROM orders'));
        self::assertStringNotContainsString('customer1@', serialize($this->api->requests));
        self::assertStringNotContainsString('Casey', serialize($this->api->requests));
    }

    public function testASecondCheckoutClosesTheFirstSession(): void
    {
        $this->session();
        $this->session();

        self::assertSame([
            '/v1/checkout/sessions',
            '/v1/checkout/sessions/cs_test_1/expire',
            '/v1/checkout/sessions',
        ], array_column($this->api->requests, 'path'));
    }

    public function testACheckoutThatAnotherOneOvertakesClosesItsSession(): void
    {
        $newer = null;
        $this->api->meanwhile = function () use (&$newer): void {
            $newer = $this->checkOut();
        };

        $older = $this->checkOut();

        self::assertInstanceOf(Answer::class, $newer);
        self::assertSame(201, $newer->status);
        self::assertSame([409, 'This payment is over.'], [$older->status, $older->json()['title']]);
        self::assertSame(['expired', 'pending'], self::statuses());
        // The newer request got its session first. The older one's is the second.
        self::assertSame(['cs_test_2', 'cs_test_1'], self::column('SELECT session_id FROM orders ORDER BY id'));
        self::assertSame('/v1/checkout/sessions/cs_test_2/expire', $this->api->requests[2]['path']);
    }

    public function testAStripeThatIsDownGets503AndTheOrderExpires(): void
    {
        $this->api->isDown = true;

        $log = self::logged(fn(): Answer => $this->checkOut(), 503);

        self::assertStringContainsString('Stripe opened no session.', $log);
        self::assertSame(['expired'], self::statuses());
        self::assertSame([['Happy 30', 2]], $this->cart());
    }

    public function testARefusedKeyNeverShows(): void
    {
        foreach (['sk_test_', 'rk_test_', 'rkcs_test_', 'whsec_'] as $start) {
            $this->api->error = "Invalid API Key provided: {$start}" . '****fake';

            $log = self::logged(function (): Answer {
                $answer = $this->checkOut();
                self::assertSame("The payment page can't be opened. Try again in a moment.", $answer->json()['title']);

                return $answer;
            }, 503);

            self::assertStringContainsString('Invalid API Key provided: (hidden)', $log);
            self::assertStringNotContainsString('fake', $log);
        }
    }

    public function testStripeGets5SecondsToConnectAnd15ToAnswer(): void
    {
        new StripeProvider(FakeStripe::settings(), 'http://localhost:8080');
        $client = new ReflectionProperty(ApiRequestor::class, '_httpClient')->getValue();

        self::assertInstanceOf(CurlClient::class, $client);
        self::assertSame([5, 15], [$client->getConnectTimeout(), $client->getTimeout()]);
    }

    public function testARunOutStripeOrderWaitsForItsEvent(): void
    {
        $this->session();
        $this->wait(3600);
        $this->stripe = null;
        self::assertSame(404, $this->asAccount('GET', '/api/payments/mock/cs_test_1', $this->token)->status);

        self::assertSame(['pending'], self::statuses());
    }
}
