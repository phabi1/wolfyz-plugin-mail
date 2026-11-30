<?php

namespace Wolf\Mail;

class Admin
{
    private const PAGE = 'wolf_mail';
    private const GROUP = 'wolf_mail_settings';

    public function setup()
    {
        add_action('admin_menu', [$this, 'registerMenu']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_post_wolf_mail_test', [$this, 'sendTestMail']);
    }

    public function registerMenu()
    {
        add_submenu_page(
            'options-general.php',
            'Wolf Mail',
            'Wolf Mail',
            'manage_options',
            self::PAGE,
            [$this, 'renderSettingsPage']
        );
    }

    public function registerSettings()
    {
        register_setting(self::GROUP, 'wolf_mail_enabled');
        register_setting(self::GROUP, 'wolf_mail_sandbox');
        register_setting(self::GROUP, 'wolf_mail_api_key', [
            // Empty field: keep the stored key (it is never displayed).
            'sanitize_callback' => fn ($value) => ($value === '' || $value === null)
                ? get_option('wolf_mail_api_key', '')
                : trim((string) $value),
        ]);
        register_setting(self::GROUP, 'wolf_mail_sender_email', [
            'sanitize_callback' => 'sanitize_email',
        ]);
        register_setting(self::GROUP, 'wolf_mail_sender_name', [
            'sanitize_callback' => 'sanitize_text_field',
        ]);

        add_settings_section(self::GROUP, 'Brevo', [$this, 'renderSectionText'], self::GROUP);

        $fields = [
            'wolf_mail_enabled' => ['Send wp_mail() with Brevo', 'renderEnabledField'],
            'wolf_mail_api_key' => ['API key', 'renderApiKeyField'],
            'wolf_mail_sender_email' => ['Sender email', 'renderSenderEmailField'],
            'wolf_mail_sender_name' => ['Sender name', 'renderSenderNameField'],
            'wolf_mail_sandbox' => ['Sandbox mode', 'renderSandboxField'],
        ];
        foreach ($fields as $id => [$label, $callback]) {
            add_settings_field($id, $label, [$this, $callback], self::GROUP, self::GROUP);
        }
    }

    public function renderSectionText()
    {
        echo '<p>Transactional emails of the site go through the Brevo API '
            . '(Brevo &gt; SMTP &amp; API &gt; API keys). The sender address must be a sender verified in Brevo.</p>';
    }

    public function renderEnabledField()
    {
        echo '<label><input type="checkbox" name="wolf_mail_enabled" value="1"' . checked(1, get_option('wolf_mail_enabled', ''), false) . '> '
            . 'All the emails of WordPress and of the plugins (wp_mail) are sent with Brevo</label>';
    }

    public function renderApiKeyField()
    {
        if (Settings::apiKeyFromConstant()) {
            echo '<p><code>WOLF_MAIL_BREVO_API_KEY</code> is defined in wp-config.php.</p>';
            return;
        }
        $placeholder = get_option('wolf_mail_api_key', '') !== '' ? 'Unchanged' : 'xkeysib-...';
        echo '<input type="password" name="wolf_mail_api_key" value="" class="regular-text" autocomplete="new-password" placeholder="' . esc_attr($placeholder) . '">';
    }

    public function renderSenderEmailField()
    {
        if (defined('WOLF_MAIL_SENDER_EMAIL')) {
            echo '<p><code>' . esc_html(Settings::senderEmail()) . '</code> (WOLF_MAIL_SENDER_EMAIL)</p>';
            return;
        }
        echo '<input type="email" name="wolf_mail_sender_email" value="' . esc_attr(get_option('wolf_mail_sender_email', '')) . '" class="regular-text" placeholder="contact@rollerlesloups.fr">';
    }

    public function renderSenderNameField()
    {
        if (defined('WOLF_MAIL_SENDER_NAME')) {
            echo '<p>' . esc_html(Settings::senderName()) . ' (WOLF_MAIL_SENDER_NAME)</p>';
            return;
        }
        echo '<input type="text" name="wolf_mail_sender_name" value="' . esc_attr(get_option('wolf_mail_sender_name', '')) . '" class="regular-text" placeholder="' . esc_attr(get_bloginfo('name')) . '">';
    }

    public function renderSandboxField()
    {
        echo '<label><input type="checkbox" name="wolf_mail_sandbox" value="1"' . checked(1, get_option('wolf_mail_sandbox', ''), false) . '> '
            . 'Brevo validates the emails but does not deliver them (development)</label>';
    }

    public function sendTestMail()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Forbidden', 403);
        }
        check_admin_referer('wolf_mail_test');

        $to = isset($_POST['to']) ? sanitize_email(wp_unslash((string) $_POST['to'])) : '';
        $result = ['wolf_mail_test' => 'error'];

        try {
            $message = new Message($to, 'Wolf Mail: test email');
            $message->setHtml('<p>This email was sent by <strong>' . esc_html(get_bloginfo('name')) . '</strong> through the Brevo API.</p>');
            $message->setText('This email was sent by ' . get_bloginfo('name') . ' through the Brevo API.');
            $message->tags = ['wolf-mail-test'];
            $messageId = BrevoMailer::fromSettings()->send($message);
            $result = ['wolf_mail_test' => 'ok', 'wolf_mail_id' => rawurlencode($messageId)];
        } catch (MailException $e) {
            set_transient('wolf_mail_test_error_' . get_current_user_id(), $e->getMessage(), 60);
        }

        wp_safe_redirect(add_query_arg($result, admin_url('options-general.php?page=' . self::PAGE)));
        exit;
    }

    public function renderSettingsPage()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (isset($_GET['settings-updated'])) {
            add_settings_error('wolf_mail_messages', 'wolf_mail_saved', __('Settings Saved', 'wolf-mail'), 'updated');
        }
        if (($_GET['wolf_mail_test'] ?? '') === 'ok') {
            $id = sanitize_text_field(wp_unslash((string) ($_GET['wolf_mail_id'] ?? '')));
            add_settings_error('wolf_mail_messages', 'wolf_mail_test', 'Test email sent (' . esc_html($id) . ').', 'updated');
        } elseif (($_GET['wolf_mail_test'] ?? '') === 'error') {
            $key = 'wolf_mail_test_error_' . get_current_user_id();
            $error = (string) get_transient($key);
            delete_transient($key);
            add_settings_error('wolf_mail_messages', 'wolf_mail_test', 'Test email failed: ' . esc_html($error ?: 'invalid address'), 'error');
        }
        if (Settings::enabled() && !Settings::configured()) {
            add_settings_error('wolf_mail_messages', 'wolf_mail_incomplete', 'Brevo is enabled but the API key or the sender email is missing: WordPress still sends the emails itself.', 'warning');
        }

        settings_errors('wolf_mail_messages');
        ?>
        <div class="wrap">
            <h1>Wolf Mail Settings</h1>
            <form method="post" action="options.php">
                <?php settings_fields(self::GROUP); ?>
                <?php do_settings_sections(self::GROUP); ?>
                <?php submit_button(); ?>
            </form>

            <h2>Test</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="wolf_mail_test">
                <?php wp_nonce_field('wolf_mail_test'); ?>
                <input type="email" name="to" required class="regular-text" value="<?php echo esc_attr(wp_get_current_user()->user_email); ?>">
                <?php submit_button('Send a test email', 'secondary', 'submit', false); ?>
            </form>
        </div>
        <?php
    }
}
