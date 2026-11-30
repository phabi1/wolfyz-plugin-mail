<?php

namespace Wolf\Mail;

/**
 * Options of the settings page. The constants of wp-config.php win over them:
 * WOLF_MAIL_BREVO_API_KEY, WOLF_MAIL_SENDER_EMAIL, WOLF_MAIL_SENDER_NAME.
 */
class Settings
{
    public static function apiKey(): string
    {
        return defined('WOLF_MAIL_BREVO_API_KEY')
            ? (string) WOLF_MAIL_BREVO_API_KEY
            : (string) get_option('wolf_mail_api_key', '');
    }

    public static function apiKeyFromConstant(): bool
    {
        return defined('WOLF_MAIL_BREVO_API_KEY');
    }

    public static function senderEmail(): string
    {
        return defined('WOLF_MAIL_SENDER_EMAIL')
            ? (string) WOLF_MAIL_SENDER_EMAIL
            : (string) get_option('wolf_mail_sender_email', '');
    }

    public static function senderName(): string
    {
        if (defined('WOLF_MAIL_SENDER_NAME')) {
            return (string) WOLF_MAIL_SENDER_NAME;
        }
        $name = (string) get_option('wolf_mail_sender_name', '');
        return $name !== '' ? $name : (string) get_bloginfo('name');
    }

    /** wp_mail() goes through Brevo */
    public static function enabled(): bool
    {
        return (bool) get_option('wolf_mail_enabled', '');
    }

    /** Brevo accepts the emails but does not deliver them */
    public static function sandbox(): bool
    {
        return (bool) get_option('wolf_mail_sandbox', '');
    }

    public static function configured(): bool
    {
        return self::apiKey() !== '' && is_email(self::senderEmail());
    }
}
