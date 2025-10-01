<?php
if (!defined('ABSPATH')) exit;

class Wifi_Admin {
    private $opt_name = 'wca_options';
    private $log_name = 'wca_logs';

    public function __construct(){
        add_action('admin_menu', array($this,'admin_menu'));
        add_action('admin_init', array($this,'register_settings'));
        // AJAX işlemi için action ekle
        add_action('wp_ajax_wca_unblock_all', array($this,'ajax_unblock_all'));
    }

    public function register_settings(){
        register_setting($this->opt_name, $this->opt_name, array($this,'sanitize'));
    }

    public function sanitize($input){
        $out = array();
        $out['secret_key'] = sanitize_text_field($input['secret_key']);
        $out['ssid'] = sanitize_text_field($input['ssid']);
        $out['wifi_pass'] = sanitize_text_field($input['wifi_pass']);
        $out['code_length'] = max(6,intval($input['code_length'])); // minimum 6
        $out['code_type'] = in_array($input['code_type'], array('numeric','alnum')) ? $input['code_type'] : 'alnum';
        $out['admin_email'] = sanitize_email($input['admin_email']);
        $out['telegram_token'] = sanitize_text_field($input['telegram_token']);
        $out['telegram_chat_id'] = sanitize_text_field($input['telegram_chat_id']);
        $out['attempts_limit'] = max(1,intval($input['attempts_limit']));
        $out['block_minutes'] = max(1,intval($input['block_minutes']));
        return $out;
    }

    public function admin_menu(){
        add_options_page('Wifi Code Access', 'Wifi Code', 'manage_options', 'wca-settings', array($this,'settings_page'));
    }

    public function settings_page(){
        if(!current_user_can('manage_options')) return;
        $opts = get_option($this->opt_name, $this->defaults());
        $nonce = wp_create_nonce('wca_nonce');
        ?>
        <div class="wrap">
            <h1>Wifi Code Access Ayarları</h1>
            <form method="post" action="options.php" id="wca-options-form">
                <?php settings_fields($this->opt_name); ?>
                <table class="form-table">
                    <tr><th>Gizli Anahtar (Secret Key)</th>
                        <td>
                            <input name="<?php echo $this->opt_name; ?>[secret_key]" value="<?php echo esc_attr($opts['secret_key']); ?>" class="regular-text" readonly id="wca-secret-input">
                            <p class="description">Opsiyonel. Kod üretimini daha benzersiz hale getirir. Sunucu tarafında 'Anahtarı Yenile' ile güvenli şekilde güncellenir.</p>
                            <button class="button" id="wca-regenerate-secret">Anahtarı Yenile (server-side)</button>
                        </td>
                    </tr>
                    <tr><th>SSID</th><td><input name="<?php echo $this->opt_name; ?>[ssid]" value="<?php echo esc_attr($opts['ssid']); ?>" class="regular-text"></td></tr>
                    <tr><th>Wi-Fi Şifresi</th><td><input name="<?php echo $this->opt_name; ?>[wifi_pass]" value="<?php echo esc_attr($opts['wifi_pass']); ?>" class="regular-text"></td></tr>
                    <tr><th>Kod Uzunluğu</th><td><input type="number" min="6" max="10" name="<?php echo $this->opt_name; ?>[code_length]" value="<?php echo esc_attr($opts['code_length']); ?>"></td></tr>
                    <tr><th>Kod Tipi</th><td>
                        <select name="<?php echo $this->opt_name; ?>[code_type]">
                            <option value="alnum" <?php selected($opts['code_type'],'alnum'); ?>>Harf + Rakam (Önerilen)</option>
                            <option value="numeric" <?php selected($opts['code_type'],'numeric'); ?>>Sadece rakam</option>
                        </select>
                    </td></tr>
                    <tr><th>Admin E-posta</th><td><input type="email" name="<?php echo $this->opt_name; ?>[admin_email]" value="<?php echo esc_attr($opts['admin_email']); ?>" class="regular-text"></td></tr>
                    <tr><th>Telegram Bot Token</th><td><input name="<?php echo $this->opt_name; ?>[telegram_token]" value="<?php echo esc_attr($opts['telegram_token']); ?>" class="regular-text"></td></tr>
                    <tr><th>Telegram Chat ID</th><td><input name="<?php echo $this->opt_name; ?>[telegram_chat_id]" value="<?php echo esc_attr($opts['telegram_chat_id']); ?>" class="regular-text"></td></tr>
                    <tr><th>Hatalı Deneme Limiti</th><td><input type="number" min="1" name="<?php echo $this->opt_name; ?>[attempts_limit]" value="<?php echo esc_attr($opts['attempts_limit']); ?>"></td></tr>
                    <tr><th>Engelleme Süresi (dk)</th><td><input type="number" min="1" name="<?php echo $this->opt_name; ?>[block_minutes]" value="<?php echo esc_attr($opts['block_minutes']); ?>"></td></tr>
                </table>
                <?php submit_button(); ?>
            </form>

            <h2>Günlük Kod (Yönetici)</h2>
            <p><code id="wca-daily-code" style="font-size:1.2em;color:#111;background:#fff;padding:6px;border-radius:4px;"><?php echo esc_html( $this->generate_daily_code() ); ?></code>
            <button class="button" id="wca-refresh">Yenile</button>
            <button class="button button-primary" id="wca-send-now">Telegram &amp; E-posta Gönder</button></p>

            <h2>Log (son 200)</h2>
            <pre style="max-height:300px;overflow:auto;background:#fff;border:1px solid #ddd;padding:10px;"><?php echo esc_html(print_r(get_option($this->log_name, array()), true)); ?></pre>

            <!-- Tüm blokajları kaldırma butonu -->
            <h2>Tüm Blokajları Kaldır</h2>
            <button class="button button-danger" id="wca-unblock-all">Tüm Engelleri Kaldır</button>
            <div id="wca-unblock-all-result" style="margin-top:10px;"></div>
        </div>

        <script>
        (function(){
            var nonce = '<?php echo $nonce; ?>';
            document.getElementById('wca-refresh').addEventListener('click', function(e){
                e.preventDefault();
                fetch(ajaxurl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: (function(){
                        var fd = new FormData();
                        fd.append('action','wca_refresh_code');
                        fd.append('wca_nonce', nonce);
                        return fd;
                    })()
                }).then(function(r){ return r.json(); }).then(function(json){
                    if(json && json.success && json.data && json.data.code){
                        document.getElementById('wca-daily-code').textContent = json.data.code;
                    } else {
                        alert('Güncelleme başarısız.');
                    }
                }).catch(function(){ alert('Sunucu hatası.'); });
            });

            document.getElementById('wca-send-now').addEventListener('click', function(e){
                e.preventDefault();
                if(!confirm('Bugünün kodunu şimdi Telegram ve e-posta ile göndermek istiyor musunuz?')) return;
                fetch(ajaxurl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: (function(){
                        var fd = new FormData();
                        fd.append('action','wca_send_now');
                        fd.append('wca_nonce', nonce);
                        return fd;
                    })()
                }).then(function(r){ return r.json(); }).then(function(json){
                    if(json && json.success){
                        alert('Gönderim tetiklendi. Telegram/e-posta ayarlarınızı kontrol edin.');
                    } else {
                        alert('Gönderim sırasında hata oluştu.');
                    }
                }).catch(function(){ alert('Sunucu hatası.'); });
            });

            document.getElementById('wca-regenerate-secret').addEventListener('click', function(e){
                e.preventDefault();
                if(!confirm('Gizli anahtarı sunucuda yenilemek ve yeni günlük kodu Telegram/e-posta ile göndermek istiyor musunuz?')) return;
                fetch(ajaxurl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: (function(){
                        var fd = new FormData();
                        fd.append('action','wca_regenerate_secret');
                        fd.append('wca_nonce', nonce);
                        return fd;
                    })()
                }).then(function(r){ return r.json(); }).then(function(json){
                    if(json && json.success && json.data){
                        document.getElementById('wca-secret-input').value = json.data.secret;
                        document.getElementById('wca-daily-code').textContent = json.data.code;
                        alert('Yeni anahtar oluşturuldu ve günlük kod Telegram/e-posta ile gönderildi (varsa).');
                    } else {
                        alert('Anahtar yenileme başarısız.');
                    }
                }).catch(function(){ alert('Sunucu hatası.'); });
            });

            // Tüm engelleri kaldırma butonu
            document.getElementById('wca-unblock-all').addEventListener('click', function(e){
                e.preventDefault();
                if(!confirm('Tüm müşteri engellerini kaldırmak istediğinize emin misiniz?')) return;
                var fd = new FormData();
                fd.append('action','wca_unblock_all');
                fd.append('wca_nonce', nonce);
                fetch(ajaxurl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: fd
                })
                .then(function(r){ return r.json(); })
                .then(function(json){
                    var resultDiv = document.getElementById('wca-unblock-all-result');
                    if(json && json.success && json.data){
                        resultDiv.textContent = json.data.message;
                    } else {
                        resultDiv.textContent = 'İşlem başarısız!';
                    }
                })
                .catch(function(){ document.getElementById('wca-unblock-all-result').textContent='Sunucu hatası!'; });
            });
        })();
        </script>
        <?php
    }

    // AJAX: Tüm blokajları kaldır
    public function ajax_unblock_all(){
        check_ajax_referer('wca_nonce','wca_nonce', true);
        if(!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Yetki yok'),403);

        global $wpdb;
        $transients = $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE '_transient_wca_ip_%'" );
        $count = 0;
        foreach($transients as $transient){
            $key = str_replace('_transient_', '', $transient);
            if(delete_transient($key)) $count++;
        }
        wp_send_json_success(array('message'=>"Toplam {$count} engel kaldırıldı."));
    }

    public function defaults(){
        return array(
            'secret_key' => wp_generate_password(32, false),
            'ssid'=>'CafeWiFi',
            'wifi_pass'=>'Cafe1234!',
            'code_length'=>6,
            'code_type'=>'alnum',
            'admin_email'=>get_option('admin_email'),
            'telegram_token'=>'',
            'telegram_chat_id'=>'',
            'attempts_limit'=>3,
            'block_minutes'=>10
        );
    }

    public function generate_daily_code($date=null){
        $opts = get_option($this->opt_name, $this->defaults());
        if(!$date) $date = gmdate('Ymd');
        $secret = !empty($opts['secret_key']) ? $opts['secret_key'] : md5($opts['ssid'] . '::' . get_bloginfo('url'));

        // characters that are safe and avoid ambiguous ones
        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $len = max(6, intval($opts['code_length']));
        $hash = hash_hmac('sha256', $date, $secret);
        // use hash bytes to pick chars
        $code = '';
        for($i=0;$i<$len;$i++){
            $hex = substr($hash, $i*2, 2);
            $idx = hexdec($hex) % strlen($chars);
            $code .= $chars[$idx];
        }
        return $code;
    }
}
