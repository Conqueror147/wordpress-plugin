<?php
if (!defined('ABSPATH')) exit;

class Wifi_Scheduler {
    private $opt_name = 'wca_options';

    public function __construct(){
        register_activation_hook(WCA_PATH . 'wifi-code-access.php', array($this,'activate'));
        register_deactivation_hook(WCA_PATH . 'wifi-code-access.php', array($this,'deactivate'));

        add_action('wca_send_daily_codes', array($this,'send_daily_codes'));
        add_action('cafe_wifi_daily_event', array($this,'send_daily_codes'));

        add_action('init', array($this,'maybe_schedule'));
    }

    public function maybe_schedule(){
        if(!wp_next_scheduled('wca_send_daily_codes')){
            $timestamp = strtotime(current_time('Y-m-d') . ' 07:00:00');
            if($timestamp <= time()) $timestamp = strtotime('+1 day', $timestamp);
            wp_schedule_event($timestamp, 'daily', 'wca_send_daily_codes');
        }
    }

    public function activate(){
        // ensure defaults exist
        $admin = new Wifi_Admin();
        if(!get_option($this->opt_name)){
            add_option($this->opt_name, $admin->defaults());
        }

        if(!wp_next_scheduled('wca_send_daily_codes')){
            $timestamp = strtotime(current_time('Y-m-d') . ' 07:00:00');
            if($timestamp <= time()) $timestamp = strtotime('+1 day', $timestamp);
            wp_schedule_event($timestamp, 'daily', 'wca_send_daily_codes');
        }
    }

    public function deactivate(){
        wp_clear_scheduled_hook('wca_send_daily_codes');
    }

    public function send_daily_codes(){
        $opts = get_option($this->opt_name, array());
        $admin_email = isset($opts['admin_email']) ? $opts['admin_email'] : get_option('admin_email');
        $admin = new Wifi_Admin();
        $code = $admin->generate_daily_code();

        // prepare nice message
        $date = date_i18n('d.m.Y');
        $message = "📶 Yeni Günlük Wi-Fi Kodu\n🔑 Kod: {$code}\n📅 Tarih: {$date}\nSSID: {$opts['ssid']}\nŞifre: {$opts['wifi_pass']}";

        // send email
        if(!empty($admin_email)){
            $subject = 'Bugünün Wi-Fi Kodu';
            wp_mail($admin_email, $subject, $message);
        }

        // send telegram
        if(!empty($opts['telegram_token']) && !empty($opts['telegram_chat_id'])){
            $token = $opts['telegram_token'];
            $chat = $opts['telegram_chat_id'];
            $msg = rawurlencode($message);
            $url = "https://api.telegram.org/bot{$token}/sendMessage?chat_id={$chat}&text={$msg}";
            wp_remote_get($url, array('timeout'=>5));
        }
    }
}
