<?php
if (!defined('ABSPATH')) exit;

class Wifi_Ajax {
    private $opt_name = 'wca_options';
    private $log_name = 'wca_logs';

    public function __construct(){
        add_action('wp_ajax_wca_check_code', array($this,'ajax_check'));
        add_action('wp_ajax_nopriv_wca_check_code', array($this,'ajax_check'));
        add_action('wp_ajax_wca_refresh_code', array($this,'ajax_refresh'));
        add_action('wp_ajax_wca_send_now', array($this,'ajax_send_now'));
        add_action('wp_ajax_wca_regenerate_secret', array($this,'ajax_regenerate_secret'));
    }

    private function ip_key(){
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        return 'wca_ip_' . md5($ip);
    }

    private function record_log($success, $code=''){
        $logs = get_option($this->log_name, array());
        $logs[] = array('time'=>current_time('mysql'),'ip'=>$_SERVER['REMOTE_ADDR'] ?? '','success'=>$success?1:0,'code'=>$code);
        if(count($logs)>200) $logs = array_slice($logs, -200);
        update_option($this->log_name, $logs);
    }

    public function ajax_check(){
        if($_SERVER['REQUEST_METHOD'] !== 'POST') wp_send_json_error(array('message'=>'Method not allowed'), 405);

        check_ajax_referer('wca_nonce','wca_nonce', true);

        $opts = get_option($this->opt_name, array());
        $ipkey = $this->ip_key();
        $data = get_transient($ipkey) ?: array('tries'=>0,'blocked_until'=>0);

        if(isset($data['blocked_until']) && time() < $data['blocked_until']){
            $remaining = $data['blocked_until'] - time();
            wp_send_json_error(array('message'=>"Lütfen {$remaining} saniye sonra tekrar deneyin."));
        }

        $user_code = sanitize_text_field($_POST['code'] ?? '');
        $admin = new Wifi_Admin();
        $expected = $admin->generate_daily_code();

        if(!empty($opts['master_code']) && hash_equals($opts['master_code'], $user_code)){
            $this->record_log(true, $user_code);
            delete_transient($ipkey);
            wp_send_json_success(array('wifi'=>sanitize_text_field($opts['wifi_pass']),'ssid'=>sanitize_text_field($opts['ssid'])));
        }

        if(hash_equals($expected, $user_code)){
            $this->record_log(true, $user_code);
            delete_transient($ipkey);
            wp_send_json_success(array('wifi'=>sanitize_text_field($opts['wifi_pass']),'ssid'=>sanitize_text_field($opts['ssid'])));
        } else {
            $data['tries'] = intval($data['tries']) + 1;
            $limit = intval($opts['attempts_limit'] ?? 3);
            if($data['tries'] >= $limit){
                $data['blocked_until'] = time() + intval($opts['block_minutes'] ?? 10)*60;
            }
            set_transient($ipkey, $data, intval($opts['block_minutes'] ?? 10)*60 + 30);
            $this->record_log(false, $user_code);
            wp_send_json_error(array('message'=>'Geçersiz kod.'));
        }
    }

    // admin helper to refresh daily code preview (for admin UI)
    public function ajax_refresh(){
        check_ajax_referer('wca_nonce','wca_nonce', true);
        $admin = new Wifi_Admin();
        wp_send_json_success(array('code'=>$admin->generate_daily_code()));
    }

    // admin action: send now (email + telegram)
    public function ajax_send_now(){
        check_ajax_referer('wca_nonce','wca_nonce', true);
        if(!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Yetki yok'),403);

        do_action('wca_send_daily_codes');

        wp_send_json_success(array('message'=>'Gönderim tetiklendi'));
    }

    // regenerate secret server-side and trigger send
    public function ajax_regenerate_secret(){
        check_ajax_referer('wca_nonce','wca_nonce', true);
        if(!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Yetki yok'),403);

        $opts = get_option($this->opt_name, array());
        $new = wp_generate_password(32, false);
        $opts['secret_key'] = $new;
        update_option($this->opt_name, $opts);

        // trigger send now using new secret
        do_action('wca_send_daily_codes');

        $admin = new Wifi_Admin();
        $code = $admin->generate_daily_code();

        wp_send_json_success(array('secret'=>$new,'code'=>$code));
    }
}
