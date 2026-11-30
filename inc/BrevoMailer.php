<?php

namespace Wolf\Mail;

/**
 * Sends transactional emails with the Brevo API (POST /v3/smtp/email).
 *
 * The API key comes from the WOLF_MAIL_BREVO_API_KEY constant (wp-config.php,
 * preferred in production) or from the settings page.
 */
class BrevoMailer
{
    public const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

    public function __construct(
        private readonly string $apiKey,
        private readonly array $defaultSender,
        private readonly bool $sandbox = false,
    ) {
    }

    public static function fromSettings(): self
    {
        $sender = ['email' => Settings::senderEmail()];
        if (Settings::senderName() !== '') {
            $sender['name'] = Settings::senderName();
        }

        return new self(Settings::apiKey(), $sender, Settings::sandbox());
    }

    /**
     * @return string Brevo message id
     * @throws MailException
     */
    public function send(Message $message): string
    {
        if ($this->apiKey === '') {
            throw new MailException('Brevo API key is not configured');
        }
        if ($message->to === []) {
            throw new MailException('The email has no recipient');
        }
        if ($message->html === null && $message->text === null) {
            throw new MailException('The email has no content');
        }

        $sender = $message->from ?? $this->defaultSender;
        if (($sender['email'] ?? '') === '') {
            throw new MailException('No sender address: set one in Settings > Wolf Mail');
        }

        $payload = [
            'sender' => $sender,
            'to' => $message->to,
            'subject' => $message->subject,
        ];
        if ($message->html !== null) {
            $payload['htmlContent'] = $message->html;
        }
        if ($message->text !== null) {
            $payload['textContent'] = $message->text;
        }
        foreach (['cc' => $message->cc, 'bcc' => $message->bcc, 'attachment' => $message->attachments, 'tags' => $message->tags] as $key => $value) {
            if ($value !== []) {
                $payload[$key] = $value;
            }
        }
        if ($message->replyTo !== null) {
            $payload['replyTo'] = $message->replyTo;
        }

        $headers = $message->headers;
        if ($this->sandbox) {
            // Validated by Brevo but never delivered
            $headers['X-Sib-Sandbox'] = 'drop';
        }
        if ($headers !== []) {
            $payload['headers'] = $headers;
        }

        $response = wp_remote_post(self::ENDPOINT, [
            'timeout' => 15,
            'headers' => [
                'accept' => 'application/json',
                'content-type' => 'application/json',
                'api-key' => $this->apiKey,
            ],
            'body' => wp_json_encode($payload),
        ]);

        if (is_wp_error($response)) {
            throw new MailException('Brevo request failed: ' . $response->get_error_message());
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($status < 200 || $status >= 300) {
            $detail = is_array($body) ? trim(($body['code'] ?? '') . ' ' . ($body['message'] ?? '')) : '';
            throw new MailException(sprintf('Brevo answered %d%s', $status, $detail !== '' ? ': ' . $detail : ''), $status);
        }

        return is_array($body) ? (string) ($body['messageId'] ?? '') : '';
    }
}
