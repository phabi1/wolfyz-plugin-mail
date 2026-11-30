<?php

/*
Plugin Name: Wolf Mail
Plugin URI: http://www.rollerlesloups.fr/
Description: Sends the site's emails through the Brevo transactional API (wp_mail and the wolf-mail.mailer service).
Author: Phabi1
Version: 0.1.0
Author URI: http://www.rollerlesloups.fr/
Requires plugins: wolf
Text Domain: wolf-mail
Domain Path: /languages
*/

if (!defined('ABSPATH')) {
    exit;
}

require __DIR__ . '/vendor/autoload.php';

define('WOLF_MAIL_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WOLF_MAIL_PLUGIN_VERSION', '0.1.0');

$plugin = new \Wolf\Mail\Plugin();
$plugin->run();
