<?php

namespace Wolf\Mail;

class Plugin
{
    public function run()
    {
        // wp_mail() goes through Brevo when the plugin is enabled and set up
        add_filter('pre_wp_mail', [new WpMailTransport(), 'send'], 10, 2);

        if (is_admin()) {
            $admin = new Admin();
            $admin->setup();
        }
    }
}
