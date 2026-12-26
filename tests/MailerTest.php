<?php

use GislerCMS\Model\Mailer;
use PHPUnit\Framework\TestCase;

final class MailerTest extends TestCase
{
    const CONFIG = [
        'smtp' => true,
        'host' => 'mail.example.com',
        'smtpauth' => true,
        'username' => 'user',
        'password' => 'pass',
        'smtpsecure' => 'ssl',
        'port' => 465,
        'default_email' => 'info@example.com',
        'default_name' => 'Büro GislerCMS'
    ];

    public function testUsesSmtpSettings(): void
    {
        $mailer = new Mailer(self::CONFIG);

        $this->assertSame('smtp', $mailer->Mailer);
        $this->assertSame('mail.example.com', $mailer->Host);
        $this->assertTrue($mailer->SMTPAuth);
        $this->assertSame('user', $mailer->Username);
        $this->assertSame('pass', $mailer->Password);
        $this->assertSame('ssl', $mailer->SMTPSecure);
        $this->assertSame(465, $mailer->Port);
    }

    public function testUsesPhpMailWithoutSmtp(): void
    {
        $mailer = new Mailer(['smtp' => false] + self::CONFIG);

        $this->assertSame('mail', $mailer->Mailer);
    }

    public function testBuildsUtf8MessageFromDefaultSender(): void
    {
        $mailer = new Mailer(self::CONFIG);
        $mailer->addAddress('zoe@example.org', 'Zoë');
        $mailer->Subject = 'Grüsse';
        $mailer->Body = 'Schöne Grüsse';

        $this->assertTrue($mailer->preSend(), $mailer->ErrorInfo);
        $headers = iconv_mime_decode_headers($mailer->getSentMIMEMessage(), 0, 'UTF-8');
        $this->assertSame('Büro GislerCMS <info@example.com>', $headers['From']);
        $this->assertSame('Zoë <zoe@example.org>', $headers['To']);
        $this->assertSame('Grüsse', $headers['Subject']);
        $this->assertStringContainsString('Schöne Grüsse', $mailer->getSentMIMEMessage());
    }

    /**
     * The mailer settings of a module have no default sender, the module sets its own one
     */
    public function testSenderCanBeReplaced(): void
    {
        $mailer = new Mailer(self::CONFIG);
        $mailer->setFrom('modul@example.com', 'Modul');

        $this->assertSame('modul@example.com', $mailer->From);
        $this->assertSame('Modul', $mailer->FromName);
    }
}
