<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\Config\MailSettings;
use TraceXact\Mail\MailFailed;
use TraceXact\Mail\Message;
use TraceXact\Mail\SmtpMailer;

/**
 * Most of these tests talk to a small mail server of their own on this machine.
 */
final class SmtpMailerTest extends TestCase
{
    /** @var ?resource */
    private $process = null;

    /** @var array<int, resource> */
    private array $pipes = [];

    protected function tearDown(): void
    {
        $this->stop();
    }

    private function stop(): void
    {
        if ($this->process !== null) {
            fclose($this->pipes[1]);
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }
    }

    public function testAMailGoesOutAsPlainText(): void
    {
        $port = $this->start('ok');
        $this->mailer($port)->send(new Message('sam@example.test', 'Your order is paid', "<b>Čaj</b>\nTotal\n"));
        $told = $this->told();

        self::assertStringContainsString("MAIL FROM:<shop@tracexact.test>\r\n", $told);
        self::assertStringContainsString("RCPT TO:<sam@example.test>\r\n", $told);
        self::assertStringContainsString("\r\nFrom: TraceXact <shop@tracexact.test>\r\n", $told);
        self::assertStringContainsString("\r\nSubject: Your order is paid\r\n", $told);
        self::assertStringContainsString("\r\nContent-Type: text/plain; charset=utf-8\r\n", $told);
        self::assertStringContainsString("\r\n\r\n<b>Čaj</b>\r\nTotal\r\n", $told);
        // Neither the library nor the container is named.
        self::assertStringNotContainsStringIgnoringCase('mailer', $told);
        self::assertMatchesRegularExpression('/^Message-ID: <[^@]+@tracexact\.test>\r$/m', $told);
        self::assertStringStartsWith("EHLO tracexact.test\r\n", $told);
    }

    public function testARefusalIsNamedWithoutTheEmail(): void
    {
        foreach (['refuse', 'closed'] as $how) {
            self::assertSame('The mail server refused it.', $this->failure($this->start($how)), $how);
            $this->stop();
        }
    }

    public function testASilentServerEndsTheWait(): void
    {
        // Each wait lasts a second here and the whole mail two. Without the second limit mute and late
        // take three.
        foreach (['silent' => 1.9, 'mute' => 2.9, 'late' => 2.9] as $how => $most) {
            $port = $this->start($how);
            $begin = microtime(true);

            self::assertSame("The mail server didn't answer.", $this->failure($port), $how);

            self::assertLessThan($most, microtime(true) - $begin, $how);
            $this->stop();
        }

        self::assertSame([5, 10], [SmtpMailer::WAIT_SECONDS, SmtpMailer::MAIL_SECONDS]);
    }

    public function testAClosedPortIsNoAnswer(): void
    {
        self::assertSame("The mail server didn't answer.", $this->failure(1));
    }

    public function testAnAddressTheLibraryCantWriteToNeverReachesTheServer(): void
    {
        // Register takes this one. Port 1 would give another line.
        self::assertSame(
            "The mail library can't write to this address.",
            $this->failure(1, 'a(b@example.test'),
        );
    }

    private function failure(int $port, string $to = 'sam@example.test'): string
    {
        try {
            $this->mailer($port)->send(new Message($to, 'Hello', 'Hello'));
        } catch (MailFailed $e) {
            return $e->getMessage();
        }

        self::fail('The mail went out.');
    }

    private function mailer(int $port): SmtpMailer
    {
        $settings = new MailSettings('127.0.0.1', $port, 'shop@tracexact.test');

        return new SmtpMailer($settings, waitSeconds: 1, mailSeconds: 2);
    }

    private function start(string $how): int
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/Support/smtp-server.php'],
            [1 => ['pipe', 'w']],
            $this->pipes,
            null,
            ['SMTP_TEST' => $how],
        );
        self::assertIsResource($process);
        $this->process = $process;

        return (int) fgets($this->pipes[1]);
    }

    private function told(): string
    {
        return (string) stream_get_contents($this->pipes[1]);
    }
}
