<?php
if (!defined('ABSPATH')) exit;

class Wifi_Shortcode {
    private $opt_name = 'wca_options';
    public function __construct(){
        add_shortcode('wifi_code_checker', array($this,'shortcode'));
        add_action('wp_enqueue_scripts', array($this,'enqueue_assets'));
    }

    public function enqueue_assets(){
        wp_enqueue_style('wca-style', WCA_URL . 'assets/css/wifi.css', array(), '1.1');
        wp_enqueue_script('qrcodejs', 'https://cdn.jsdelivr.net/npm/qrcodejs2@0.0.2/qrcode.min.js', array(), null, true);
        wp_enqueue_script('wca-js', WCA_URL . 'assets/js/wifi.js', array('jquery','qrcodejs'), '1.1', true);

        $opts = get_option($this->opt_name, array());
        wp_localize_script('wca-js', 'WCA', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wca_nonce'),
            'code_length' => intval($opts['code_length'] ?? 6),
            'code_type' => $opts['code_type'] ?? 'alnum',
            'strings' => array(
                'checking' => 'Kontrol ediliyor...',
                'server_error' => 'Sunucu hatası.',
                'copied' => 'Kopyalandı'
            )
        ));
    }

    public function shortcode($atts=array()){
        $opts = get_option($this->opt_name, array());
        ob_start();
        ?>
        <div id="wca-wrapper">
            <h2>Wi‑Fi Erişimi</h2>
            <form id="wca-form" class="wca-form">
                <input type="text" id="wca-code" maxlength="<?php echo esc_attr($opts['code_length'] ?? 6); ?>" placeholder="Günlük Kod" required>
                <button type="submit" class="wca-btn">Göster</button>
            </form>
            <div id="wca-result" aria-live="polite"></div>
        </div>
        <?php
        return ob_get_clean();
    }
}
