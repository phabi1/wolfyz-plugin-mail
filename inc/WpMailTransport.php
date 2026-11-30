<?php

namespace Wolf\Mail;

/**
 * Sends wp_mail() through Brevo (pre_wp_mail filter) once the plugin is
 * enabled and set up; PHPMailer is not used anymore. Fires wp_mail_failed and
 * wp_mail_succeeded like wp_mail().
 *
 * Brevo only accepts verified senders: the email always leaves from the
 * configured sender address. A different From address given by the caller
 * becomes the Reply-To (unless there already is one), its name is kept.
 */
class WpMailTransport
{
    /** Headers that only make sense for PHPMailer's MIME message */
    private const SKIPPED_HEADERS = ['mime-version', 'content-transfer-encoding', 'content-disposition', 'date', 'message-id', 'to', 'subject'];

    /**
     * @param null|bool $return  short-circuit value of another plugin
     * @param array     $atts    to, subject, message, headers, attachments
     */
    public function send($return, array $atts)
    {
        if ($return !== null || !Settings::enabled() || !Settings::configured()) {
            return $return;
        }

        $mailData = [
            'to' => $atts['to'] ?? [],
            'subject' => $atts['subject'] ?? '',
            'message' => $atts['message'] ?? '',
            'headers' => $atts['headers'] ?? [],
            'attachments' => $atts['attachments'] ?? [],
        ];

        try {
            $message = $this->buildMessage($mailData);
            $messageId = BrevoMailer::fromSettings()->send($message);
        } catch (MailException $e) {
            $mailData['phpmailer_exception_code'] = $e->getCode();
            do_action('wp_mail_failed', new \WP_Error('wp_mail_failed', $e->getMessage(), $mailData));
            return false;
        }

        $mailData['brevo_message_id'] = $messageId;
        do_action('wp_mail_succeeded', $mailData);
        return true;
    }

    private function buildMessage(array $mail): Message
    {
        $message = new Message();
        foreach ($this->addressList($mail['to']) as $address) {
            $message->addTo($address);
        }
        $message->subject = (string) $mail['subject'];

        $contentType = '';
        $from = null;
        foreach ($this->parseHeaders($mail['headers']) as [$name, $value]) {
            switch (strtolower($name)) {
                case 'from':
                    $from = Message::address($value);
                    break;
                case 'reply-to':
                    // Brevo takes one reply-to address
                    $first = $this->addressList($value)[0] ?? null;
                    if ($first !== null) {
                        $message->setReplyTo($first);
                    }
                    break;
                case 'cc':
                    foreach ($this->addressList($value) as $address) {
                        $message->addCc($address);
                    }
                    break;
                case 'bcc':
                    foreach ($this->addressList($value) as $address) {
                        $message->addBcc($address);
                    }
                    break;
                case 'content-type':
                    $contentType = strtolower(trim(explode(';', $value)[0]));
                    break;
                default:
                    if (!in_array(strtolower($name), self::SKIPPED_HEADERS, true)) {
                        $message->headers[$name] = $value;
                    }
            }
        }

        $senderEmail = Settings::senderEmail();
        $senderName = $from['name'] ?? Settings::senderName();
        if ($from !== null && strcasecmp($from['email'], $senderEmail) !== 0 && $message->replyTo === null) {
            $message->setReplyTo($from);
        }
        // Same filters as wp_mail(), applied to the verified sender
        $senderName = (string) apply_filters('wp_mail_from_name', $senderName);
        $message->setFrom($senderName !== '' ? ['email' => $senderEmail, 'name' => $senderName] : $senderEmail);

        if ($contentType === '') {
            $contentType = (string) apply_filters('wp_mail_content_type', 'text/plain');
        }
        $body = (string) $mail['message'];
        if ($body === '') {
            $body = ' ';
        }
        if ($contentType === 'text/html') {
            $message->setHtml($body);
        } else {
            $message->setText($body);
        }

        $attachments = $mail['attachments'];
        if (is_string($attachments)) {
            $attachments = $attachments === '' ? [] : explode("\n", str_replace("\r\n", "\n", $attachments));
        }
        foreach ((array) $attachments as $name => $path) {
            // wp_mail() accepts ['name.pdf' => '/path/to/file']
            $message->attachFile((string) $path, is_string($name) ? $name : null);
        }

        return $message;
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function parseHeaders(string|array $headers): array
    {
        if (is_string($headers)) {
            $headers = explode("\n", str_replace("\r\n", "\n", $headers));
        }

        $parsed = [];
        foreach ($headers as $key => $header) {
            // Also accept ['Reply-To' => 'x@y.fr']
            if (is_string($key)) {
                $header = $key . ': ' . $header;
            }
            if (!is_string($header) || !str_contains($header, ':')) {
                continue;
            }
            [$name, $value] = explode(':', $header, 2);
            $name = trim($name);
            $value = trim($value);
            if ($name !== '' && $value !== '') {
                $parsed[] = [$name, $value];
            }
        }
        return $parsed;
    }

    /**
     * "a@x.fr, \"Doe, John\" <b@x.fr>" or an array of such strings.
     *
     * @return string[]
     */
    private function addressList(string|array $addresses): array
    {
        $list = [];
        foreach ((array) $addresses as $item) {
            // Split on the commas outside of quotes
            foreach (preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', (string) $item) as $address) {
                if (trim($address) !== '') {
                    $list[] = trim($address);
                }
            }
        }
        return $list;
    }
}
