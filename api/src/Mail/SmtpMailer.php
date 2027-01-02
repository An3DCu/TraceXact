<?php

declare(strict_types=1);

namespace TraceXact\Mail;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;
use TraceXact\Config\MailSettings;

/**
 * This class sends mail over SMTP with PHPMailer.
 */
final readonly class SmtpMailer implements Mailer
{
    /** The connection gets this long. Each answer of the mail server does too. */
    public const WAIT_SECONDS = 5;

    /** One mail gets this long from its start to its end. */
    public const MAIL_SECONDS = 10;

    public function __construct(
        private MailSettings $settings,
        private int $waitSeconds = self::WAIT_SECONDS,
        private int $mailSeconds = self::MAIL_SECONDS,
    ) {}

    public function send(Message $message): void
    {
        $smtp = new BoundedSmtp($this->waitSeconds, $this->mailSeconds);
        $mail = new PHPMailer(true);
        $mail->setSMTPInstance($smtp);
        $mail->isSMTP();
        $mail->Host = $this->settings->host;
        $mail->Port = $this->settings->port;
        $mail->Timeout = $this->waitSeconds;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        // The library picks a host name for each mail unless it gets one.
        $mail->Hostname = $this->settings->domain();
        // A space keeps the library's name and version out.
        $mail->XMailer = ' ';

        try {
            $mail->setFrom($this->settings->from, 'TraceXact');
            $mail->addAddress($message->to);
            $mail->Subject = $message->subject;
            $mail->Body = $message->text;
            $mail->preSend();
        } catch (Exception) {
            throw MailFailed::badAddress();
        }

        try {
            $mail->postSend();
        } catch (Exception) {
            throw $smtp->gotEveryAnswer() ? MailFailed::refused() : MailFailed::noAnswer();
        }
    }
}
