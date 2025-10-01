<?php
/**
 * Plugin Name: Wifi Code Access
 * Plugin URI:  https://example.com
 * Description: Cafe Wi-Fi: her sabah otomatik kod üreten, Telegram ve e-posta bildirimli, güvenli ve UX odaklı eklenti.
 * Version:     1.1.0
 * Author:      Conqueror
 * Text Domain: wifi-code-access
 */

if (!defined('ABSPATH')) exit;

define('WCA_PATH', plugin_dir_path(__FILE__));
define('WCA_URL', plugin_dir_url(__FILE__));

require_once WCA_PATH . 'includes/class-wifi-admin.php';
require_once WCA_PATH . 'includes/class-wifi-ajax.php';
require_once WCA_PATH . 'includes/class-wifi-scheduler.php';
require_once WCA_PATH . 'includes/class-wifi-shortcode.php';

class Wifi_Code_Access_Plugin {
    public function __construct(){
        // instantiate classes
        new Wifi_Admin();
        new Wifi_Ajax();
        new Wifi_Scheduler();
        new Wifi_Shortcode();
    }
}

new Wifi_Code_Access_Plugin();
