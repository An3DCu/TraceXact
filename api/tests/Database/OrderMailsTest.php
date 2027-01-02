<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use RuntimeException;
use TraceXact\Ids\UuidV7;
use TraceXact\Mail\MailFailed;
use TraceXact\Mail\Message;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\ErrorLog;

final class OrderMailsTest extends PaymentTestCase
{
    private const LAST_LINES = "TraceXact\nhttp://localhost:8080\n\n"
        . "TraceXact is a made-up shop for a portfolio project. Its checkout takes no money.\n";

    public function testAPaidOrderAndEachStepSendOneMail(): void
    {
        $this->addLine('Happy 30', 3);
        $order = $this->pay($this->session());
        $email = self::column("SELECT email FROM users WHERE role = 'customer'")[0];
        $admin = $this->tokenFor('admin');

        foreach (['making', 'sent', 'delivered', 'delivered'] as $step) {
            $this->move($order, $step, $admin);
        }

        $link = "Your order is at\nhttp://localhost:8080/orders/{$order}\n\n";
        self::assertSame(
            [
                ['Your order is paid', $email],
                ['Your order is being made', $email],
                ['Your order is on its way', $email],
                ['Your order is delivered', $email],
            ],
            array_map(static fn(Message $mail): array => [$mail->subject, $mail->to], $this->mailer->sent),
        );
        self::assertSame(
            "Hello,\n\nThanks for your order. Your payment arrived.\n\n"
                . "3 x Coaster   36.00 EUR\nDelivery   5.00 EUR\nTotal   41.00 EUR\n\n"
                . $link . self::LAST_LINES,
            $this->mailer->sent[0]->text,
        );
        self::assertSame(
            [
                "Hello,\n\nWe started making your order.\n\n{$link}" . self::LAST_LINES,
                "Hello,\n\nYour order left the workshop. It goes to the address you gave us.\n\n{$link}"
                    . self::LAST_LINES,
                "Hello,\n\nYour order has arrived. Thanks for buying from us.\n\n{$link}" . self::LAST_LINES,
            ],
            array_map(static fn(Message $mail): string => $mail->text, array_slice($this->mailer->sent, 1)),
        );
    }

    public function testNoWordOfACustomerGoesIntoAMail(): void
    {
        // An award costs 45.00 EUR. The account's name is "Casey Demo".
        foreach (['evil.example', 'Two', 'Three'] as $text) {
            $this->addLine($text, 10, '01a27b6f-ed0b-784e-8e15-cfac8e70aa96');
        }

        $this->pay($this->session());

        $text = $this->mailer->sent[0]->text;
        self::assertStringContainsString(
            "\n\n10 x Award   450.00 EUR\n10 x Award   450.00 EUR\n10 x Award   450.00 EUR\n"
                . "Delivery   5.00 EUR\nTotal   1,355.00 EUR\n\n",
            $text,
        );
        self::assertStringNotContainsString('evil', $text);
        self::assertStringNotContainsString('Casey', $text);
    }

    public function testAMailGoesOutAfterTheAnswer(): void
    {
        $admin = $this->tokenFor('admin');
        $this->addLine();
        $order = $this->pay($this->session());
        $written = '';
        // The test catches what the API prints. The answer has to be there before the mail.
        $this->mailer->before = static function () use (&$written): void {
            $written = (string) ob_get_contents();
        };

        $answer = $this->move($order, 'making', $admin);

        self::assertSame(200, $answer->status);
        self::assertStringContainsString($answer->body, $written);
        self::assertNotSame('', $answer->body);
    }

    public function testAnotherFailureAfterTheAnswerNamesTheOrderToo(): void
    {
        $this->mailer->failure = new RuntimeException('The database is gone.');
        $this->addLine();
        $order = '';

        $logged = ErrorLog::during(function () use (&$order): void {
            $order = $this->pay($this->session());
        });

        self::assertStringContainsString("The mail for order {$order} failed.", $logged);
        self::assertStringContainsString('The database is gone.', $logged);
    }

    public function testOnlyAPaymentSendsAMailAndARepeatSendsNone(): void
    {
        $this->addLine();
        $declined = $this->session();
        $this->press($declined, 'decline');
        self::assertSame([], $this->mailer->sent);

        $session = $this->session();
        $this->pay($session);
        $this->press($session, 'pay');
        $this->press($session, 'decline');

        self::assertCount(1, $this->mailer->sent);
    }

    public function testAFailedMailLeavesTheStepAndLogsTheOrder(): void
    {
        $admin = $this->tokenFor('admin');
        $this->mailer->failure = MailFailed::noAnswer();
        $this->addLine();
        $order = '';

        $logged = ErrorLog::during(function () use ($admin, &$order): void {
            $order = $this->pay($this->session());
            self::assertSame(200, $this->move($order, 'making', $admin)->status);
        });

        $line = "The mail for order {$order} failed. The mail server didn't answer.";
        self::assertSame(2, substr_count($logged, $line));
        self::assertStringNotContainsString('@', $logged);
        self::assertSame(['making'], self::column('SELECT step FROM orders'));
    }

    private function pay(string $session): string
    {
        self::assertSame(200, $this->press($session, 'pay')->status);
        $id = self::column("SELECT id FROM orders WHERE status = 'paid'")[0];
        self::assertIsString($id);

        return UuidV7::toText($id);
    }

    private function press(string $session, string $button): Answer
    {
        return $this->asAccount('POST', "/api/payments/mock/{$session}/{$button}", $this->token);
    }

    private function move(string $order, string $step, string $token): Answer
    {
        return $this->asAccount('POST', "/api/staff/orders/{$order}/step", $token, ['step' => $step]);
    }
}
