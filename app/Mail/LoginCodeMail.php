<?php

declare(strict_types=1);

namespace App\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Письмо с одноразовым кодом входа. Ссылок для входа и данных аккаунта не содержит:
 * перехваченное письмо не должно давать доступ само по себе.
 */
final class LoginCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $code,
        public readonly CarbonImmutable $expiresAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Код для входа в ИИмбу',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.login-code',
            with: [
                'code' => $this->code,
                'minutes' => (int) round(now()->diffInMinutes($this->expiresAt)),
            ],
        );
    }
}
