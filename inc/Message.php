<?php

namespace Wolf\Mail;

/**
 * Email sent through Brevo. Addresses are ['email' => ..., 'name' => ...]
 * (name optional), or strings "Name <email>" / "email".
 */
class Message
{
    /** @var array<int, array{email: string, name?: string}> */
    public array $to = [];
    /** @var array<int, array{email: string, name?: string}> */
    public array $cc = [];
    /** @var array<int, array{email: string, name?: string}> */
    public array $bcc = [];
    /** @var array{email: string, name?: string}|null */
    public ?array $from = null;
    /** @var array{email: string, name?: string}|null */
    public ?array $replyTo = null;
    public string $subject = '';
    public ?string $html = null;
    public ?string $text = null;
    /** @var array<int, array{name: string, content: string}> content base64 encoded */
    public array $attachments = [];
    /** @var array<string, string> */
    public array $headers = [];
    /** @var string[] */
    public array $tags = [];

    public function __construct(array|string $to = [], string $subject = '')
    {
        // One address (string or ['email' => ...]) or a list of addresses
        $addresses = is_string($to) || isset($to['email']) ? [$to] : $to;
        foreach ($addresses as $address) {
            $this->addTo($address);
        }
        $this->subject = $subject;
    }

    public function addTo(array|string $address): static
    {
        $this->to[] = self::address($address);
        return $this;
    }

    public function addCc(array|string $address): static
    {
        $this->cc[] = self::address($address);
        return $this;
    }

    public function addBcc(array|string $address): static
    {
        $this->bcc[] = self::address($address);
        return $this;
    }

    public function setFrom(array|string $address): static
    {
        $this->from = self::address($address);
        return $this;
    }

    public function setReplyTo(array|string $address): static
    {
        $this->replyTo = self::address($address);
        return $this;
    }

    public function setHtml(string $html): static
    {
        $this->html = $html;
        return $this;
    }

    public function setText(string $text): static
    {
        $this->text = $text;
        return $this;
    }

    public function attachFile(string $path, ?string $name = null): static
    {
        if (!is_readable($path)) {
            throw new MailException(sprintf('Attachment "%s" is not readable', $path));
        }
        return $this->attach((string) file_get_contents($path), $name ?? basename($path));
    }

    public function attach(string $content, string $name): static
    {
        $this->attachments[] = ['name' => $name, 'content' => base64_encode($content)];
        return $this;
    }

    /**
     * @return array{email: string, name?: string}
     */
    public static function address(array|string $address): array
    {
        if (is_array($address)) {
            $email = trim((string) ($address['email'] ?? ''));
            $name = trim((string) ($address['name'] ?? ''));
        } elseif (preg_match('/^\s*(.*?)\s*<\s*([^>]+?)\s*>\s*$/', $address, $matches)) {
            $name = trim($matches[1], " \t\"'");
            $email = $matches[2];
        } else {
            $name = '';
            $email = trim($address);
        }

        if (!is_email($email)) {
            throw new MailException(sprintf('Invalid email address "%s"', $email));
        }

        return $name !== '' ? ['email' => $email, 'name' => $name] : ['email' => $email];
    }
}
