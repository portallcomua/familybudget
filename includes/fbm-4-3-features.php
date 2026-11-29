<?php
if (!defined('ABSPATH')) exit;

/**
 * Family Budget 4.3.4 – electricity tariffs in user settings.
 * Electricity and sharing are integrated into the existing dashboard.
 */

function fbm43_schema() {
    global $wpdb;
    $tx = $wpdb->prefix . 'fbm_transactions';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tx)) === $tx) {
        $cols = $wpdb->get_col("SHOW COLUMNS FROM {$tx}", 0);
        if (!in_array('actor_user_id', $cols, true)) {
            $wpdb->query("ALTER TABLE {$tx} ADD actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER user_id");
        }
    }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'fbm_electricity_readings';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        actor_user_id bigint(20) unsigned NOT NULL,
        period_label varchar(100) NOT NULL DEFAULT '',
        day_previous decimal(12,3) NOT NULL DEFAULT 0,
        day_current decimal(12,3) NOT NULL DEFAULT 0,
        day_tariff decimal(12,4) NOT NULL DEFAULT 0,
        night_previous decimal(12,3) NOT NULL DEFAULT 0,
        night_current decimal(12,3) NOT NULL DEFAULT 0,
        night_tariff decimal(12,4) NOT NULL DEFAULT 0,
        day_total decimal(12,2) NOT NULL DEFAULT 0,
        night_total decimal(12,2) NOT NULL DEFAULT 0,
        total decimal(12,2) NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        paid_transaction_id bigint(20) unsigned NOT NULL DEFAULT 0,
        paid_at datetime DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY user_id (user_id)
    ) {$charset};");
}
add_action('init', 'fbm43_schema', 25);

function fbm43_owner($id) {
    return function_exists('fbm_get_budget_owner_id') ? (int) fbm_get_budget_owner_id($id) : (int) $id;
}

/* Admin settings are added under the plugin's existing menu. */
add_action('admin_menu', function () {
    add_submenu_page(
        'family-budget',
        'Відображення та поширення',
        'Відображення / Поділитися',
        'manage_options',
        'fbm43-settings',
        'fbm43_admin_page'
    );
}, 99);

function fbm43_admin_page() {
    if (!current_user_can('manage_options')) return;
    if (isset($_POST['fbm43_save_settings']) && check_admin_referer('fbm43_admin_settings')) {
        update_option('fbm43_show_electricity', isset($_POST['show_electricity']) ? 1 : 0);
        update_option('fbm43_show_share', isset($_POST['show_share']) ? 1 : 0);
        update_option('fbm43_share_title', sanitize_text_field(wp_unslash($_POST['share_title'] ?? '')));
        update_option('fbm43_share_text', sanitize_textarea_field(wp_unslash($_POST['share_text'] ?? '')));
        update_option('fbm43_share_url', esc_url_raw(wp_unslash($_POST['share_url'] ?? '')));
        update_option('fbm43_share_image', esc_url_raw(wp_unslash($_POST['share_image'] ?? '')));
        echo '<div class="notice notice-success"><p>Налаштування збережено.</p></div>';
    }
    ?>
    <div class="wrap">
        <h1>Family Budget — відображення та поширення</h1>
        <form method="post">
            <?php wp_nonce_field('fbm43_admin_settings'); ?>
            <h2>Відображення в кабінеті</h2>
            <table class="form-table">
                <tr><th>Електроенергія</th><td><label><input type="checkbox" name="show_electricity" value="1" <?php checked((int)get_option('fbm43_show_electricity', 1), 1); ?>> Показувати блок електроенергії</label></td></tr>
                <tr><th>Поділитися</th><td><label><input type="checkbox" name="show_share" value="1" <?php checked((int)get_option('fbm43_show_share', 1), 1); ?>> Показувати Facebook, Viber і Telegram</label></td></tr>
            </table>
            <h2>Сторінка «Поділитися»</h2>
            <table class="form-table">
                <tr><th>Заголовок</th><td><input class="regular-text" name="share_title" value="<?php echo esc_attr(get_option('fbm43_share_title', 'Family Budget')); ?>"></td></tr>
                <tr><th>Текст</th><td><textarea class="large-text" rows="4" name="share_text"><?php echo esc_textarea(get_option('fbm43_share_text', 'Сімейний бюджет разом.')); ?></textarea></td></tr>
                <tr><th>Посилання</th><td><input class="regular-text" type="url" name="share_url" value="<?php echo esc_attr(get_option('fbm43_share_url', home_url('/'))); ?>"></td></tr>
                <tr><th>Фото / банер URL</th><td><input class="regular-text" type="url" name="share_image" value="<?php echo esc_attr(get_option('fbm43_share_image', '')); ?>"><p class="description">Завантажте зображення в Медіафайли та вставте його URL.</p></td></tr>
            </table>
            <?php submit_button('Зберегти налаштування', 'primary', 'fbm43_save_settings'); ?>
        </form>
        <p>Окремий блок поширення доступний через шорткод <code>[fbm_share]</code>.</p>
    </div>
    <?php
}

function fbm43_share_markup() {
    if (!(int)get_option('fbm43_show_share', 1)) return '';
    $title = get_option('fbm43_share_title', 'Family Budget');
    $body = get_option('fbm43_share_text', 'Сімейний бюджет разом.');
    $url = get_option('fbm43_share_url', home_url('/'));
    $image = get_option('fbm43_share_image', '');
    $message = rawurlencode($title . ' — ' . $body . ' ' . $url);
    $encoded_url = rawurlencode($url);
    $html = '<div class="fbm43-share"><strong>Поділитися Family Budget</strong>';
    if ($image) $html .= '<img src="' . esc_url($image) . '" alt="" style="display:block;max-width:180px;height:auto;margin:8px 0;border-radius:8px;">';
    $html .= '<div class="fbm43-share-links">';
    $html .= '<a target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=' . $encoded_url . '">Facebook</a>';
    $html .= '<a href="viber://forward?text=' . $message . '">Viber</a>';
    $html .= '<a target="_blank" rel="noopener" href="https://t.me/share/url?url=' . $encoded_url . '&text=' . rawurlencode($title . ' — ' . $body) . '">Telegram</a>';
    $html .= '</div></div>';
    return $html;
}
add_shortcode('fbm_share', function () {
    return fbm43_share_markup();
});

/* Integrated day/night meter card. The legacy payment form's hidden fields are kept in sync. */
add_shortcode('fbm_electricity_day_night', function () {
    if (!is_user_logged_in()) return '<p>Увійдіть, щоб внести показники електроенергії.</p>';
    global $wpdb;
    $real_user = get_current_user_id();
    $owner = fbm43_owner($real_user);
    $table = $wpdb->prefix . 'fbm_electricity_readings';
    $last = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE user_id=%d ORDER BY id DESC LIMIT 1", $owner));
    $has_baseline = (bool) $last;
    $dp = $last ? (float)$last->day_current : 0;
    $np = $last ? (float)$last->night_current : 0;
    $day_tariff = (float)get_user_meta($real_user, 'fbm_electricity_day_tariff', true);
    if ($day_tariff <= 0) $day_tariff = (float)get_user_meta($owner, 'fbm_electricity_day_tariff', true);
    $night_tariff = (float)get_user_meta($real_user, 'fbm_electricity_night_tariff', true);
    if ($night_tariff <= 0) $night_tariff = (float)get_user_meta($owner, 'fbm_electricity_night_tariff', true);
    $account = $wpdb->get_var($wpdb->prepare(
        "SELECT personal_account FROM {$wpdb->prefix}fbm_accounts WHERE user_id=%d AND service_name=%s LIMIT 1",
        $owner, 'Електроенергія'
    ));
    if (!$account && $real_user !== $owner) {
        $account = $wpdb->get_var($wpdb->prepare(
            "SELECT personal_account FROM {$wpdb->prefix}fbm_accounts WHERE user_id=%d AND service_name=%s LIMIT 1",
            $real_user, 'Електроенергія'
        ));
    }
    if (!$account) {
        $account_meta = get_user_meta($real_user, 'fbm_default_account_' . sanitize_key('Електроенергія'), true);
        $account = is_array($account_meta) ? ($account_meta['personal_account'] ?? '') : '';
    }
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE user_id=%d ORDER BY id DESC LIMIT 6", $owner));
    ob_start();
    ?>
    <div class="fbm-card fbm43-electricity" id="fbm43-electricity">
        <div class="fbm43-head">
            <h3>⚡ Електроенергія — два тарифи</h3>
            <a class="fbm43-settings-link" href="<?php echo esc_url(home_url('/my-settings/')); ?>">⚙️ Налаштування</a>
        </div>
        <p class="fbm43-muted">Особовий рахунок: <strong><?php echo esc_html($account ?: 'не вказано — заповніть у налаштуваннях'); ?></strong></p>
        <?php if (!$has_baseline): ?><p class="fbm43-baseline-note">Перше внесення: зафіксуємо початкові показники день/ніч без нарахування витрат. Розрахунок почнеться з наступного внесення.</p><?php endif; ?>
        <div class="fbm43-meter-grid">
            <section class="fbm43-tariff fbm43-day">
                <h4>☀️ День</h4>
                <div class="fbm43-line">Тариф: <strong><?php echo esc_html(number_format($day_tariff, 4, '.', '')); ?> грн/кВт·год</strong></div>
                <div class="fbm43-line">Попередній показник: <strong><?php echo esc_html(number_format($dp, 3, '.', '')); ?></strong></div>
                <label>Поточний показник<input type="number" min="<?php echo esc_attr($dp); ?>" step="0.001" id="fbm43-dc" placeholder="Введіть денний показник"></label>
                <div class="fbm43-line">Спожито: <strong id="fbm43-du">0.000 кВт·год</strong></div>
                <div class="fbm43-line">До сплати: <strong id="fbm43-da">0.00 грн</strong></div>
            </section>
            <section class="fbm43-tariff fbm43-night">
                <h4>🌙 Ніч</h4>
                <div class="fbm43-line">Тариф: <strong><?php echo esc_html(number_format($night_tariff, 4, '.', '')); ?> грн/кВт·год</strong></div>
                <div class="fbm43-line">Попередній показник: <strong><?php echo esc_html(number_format($np, 3, '.', '')); ?></strong></div>
                <label>Поточний показник<input type="number" min="<?php echo esc_attr($np); ?>" step="0.001" id="fbm43-nc" placeholder="Введіть нічний показник"></label>
                <div class="fbm43-line">Спожито: <strong id="fbm43-nu">0.000 кВт·год</strong></div>
                <div class="fbm43-line">До сплати: <strong id="fbm43-na">0.00 грн</strong></div>
            </section>
        </div>
        <input type="hidden" id="fbm43-period" value="<?php echo esc_attr(current_time('Y-m')); ?>">
        <input type="hidden" id="fbm43-has-baseline" value="<?php echo $has_baseline ? '1' : '0'; ?>">
        <input type="hidden" id="fbm43-dp" value="<?php echo esc_attr($dp); ?>">
        <input type="hidden" id="fbm43-np" value="<?php echo esc_attr($np); ?>">
        <input type="hidden" id="fbm43-dt" value="<?php echo esc_attr($day_tariff); ?>">
        <input type="hidden" id="fbm43-nt" value="<?php echo esc_attr($night_tariff); ?>">
        <div class="fbm43-total">Разом за електроенергію: <strong id="fbm43-total">0.00 грн</strong></div>
        <div class="fbm43-actions">
            <button type="button" class="btn btn-primary" id="fbm43-save-meter">💾 Зберегти показники</button>
            <button type="button" class="btn btn-primary" id="fbm43-mark-paid" <?php echo ($last && (float)$last->total > 0 && empty($last->paid_transaction_id)) ? '' : 'hidden'; ?>>✅ Сплачено</button>
            <span id="fbm43-meter-status" aria-live="polite"><?php echo ($last && !empty($last->paid_transaction_id)) ? 'Оплачено ' . esc_html($last->paid_at) : ''; ?></span>
        </div>
        <input type="hidden" name="pay_elec_meter" id="fbm43-payment-meter" value="">
        <input type="hidden" name="pay_elec_amount" id="fbm43-payment-amount" value="">
        <?php if ($rows): ?>
            <details class="fbm43-history"><summary>Історія показників</summary>
                <div class="fbm43-table-wrap"><table class="fbm-table"><thead><tr><th>Період</th><th>День, грн</th><th>Ніч, грн</th><th>Разом</th><th>Хто вніс</th></tr></thead><tbody>
                <?php foreach ($rows as $row): $actor = get_userdata((int)$row->actor_user_id); ?>
                    <tr><td><?php echo esc_html($row->period_label ?: $row->created_at); ?></td><td><?php echo esc_html(number_format((float)$row->day_total, 2)); ?></td><td><?php echo esc_html(number_format((float)$row->night_total, 2)); ?></td><td><strong><?php echo esc_html(number_format((float)$row->total, 2)); ?></strong></td><td><?php echo esc_html($actor ? $actor->display_name : '—'); ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            </details>
        <?php endif; ?>
    </div>
    <style>
    .fbm43-electricity{border:1px solid #dce7f0}.fbm43-baseline-note{padding:10px 12px;background:#fff8e5;border-radius:8px;font-size:13px}.fbm43-head{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}.fbm43-head h3{margin:0 0 10px}.fbm43-settings-link{font-size:13px;text-decoration:none;background:#f1f5f9;padding:8px 12px;border-radius:8px}.fbm43-muted{font-size:13px;color:#667085}.fbm43-meter-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.fbm43-tariff{padding:14px;border-radius:10px;background:#f8fafc}.fbm43-tariff h4{margin:0 0 12px}.fbm43-tariff label,.fbm43-period{display:block;font-size:13px;margin:8px 0}.fbm43-tariff input,.fbm43-period input{display:block;width:100%;box-sizing:border-box;margin-top:4px;padding:9px;border:1px solid #ccd5df;border-radius:6px}.fbm43-line{font-size:13px;margin-top:8px}.fbm43-total{margin:14px 0;padding:14px;background:#edf7ff;border-radius:8px;font-size:16px}.fbm43-total strong{font-size:22px}.fbm43-actions{display:flex;gap:12px;align-items:center;flex-wrap:wrap}.fbm43-share{margin-top:16px;padding-top:12px;border-top:1px solid #e5e7eb}.fbm43-share-links{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}.fbm43-share-links a{display:inline-block;padding:8px 13px;border-radius:7px;background:#eef4f8;text-decoration:none;font-weight:600}.fbm43-history{margin-top:15px}.fbm43-table-wrap{overflow-x:auto}@media(max-width:640px){.fbm43-meter-grid{grid-template-columns:1fr}.fbm43-total strong{display:block}}
    </style>
    <script>
    (function(){
        var root=document.getElementById('fbm43-electricity'); if(!root)return;
        var $=function(id){return document.getElementById(id);};
        var number=function(id){var n=parseFloat($(id).value);return Number.isFinite(n)?n:0;};
        function calculate(){
            var baseline=$('fbm43-has-baseline').value!=='1';
            var du=baseline?0:Math.max(0,number('fbm43-dc')-number('fbm43-dp'));
            var nu=baseline?0:Math.max(0,number('fbm43-nc')-number('fbm43-np'));
            var da=du*number('fbm43-dt'), na=nu*number('fbm43-nt'), total=da+na;
            $('fbm43-du').textContent=du.toFixed(3)+' кВт·год'; $('fbm43-nu').textContent=nu.toFixed(3)+' кВт·год';
            $('fbm43-da').textContent=da.toFixed(2)+' грн'; $('fbm43-na').textContent=na.toFixed(2)+' грн'; $('fbm43-total').textContent=total.toFixed(2)+' грн';
            var pm=$('fbm43-payment-meter'),pa=$('fbm43-payment-amount');
            if(pm)pm.value='День '+number('fbm43-dc')+'; ніч '+number('fbm43-nc');
            if(pa)pa.value=total.toFixed(2);
            return {du:du,nu:nu,da:da,na:na,total:total};
        }
        ['fbm43-dc','fbm43-nc','fbm43-dt','fbm43-nt'].forEach(function(id){$(id).addEventListener('input',calculate);});
        $('fbm43-save-meter').addEventListener('click',function(){
            var c=calculate(),dp=number('fbm43-dp'),dc=number('fbm43-dc'),np=number('fbm43-np'),nc=number('fbm43-nc');
            var status=$('fbm43-meter-status');
            if(dc<dp||nc<np||dc<=0||nc<=0){status.textContent=' Перевірте поточні показники: вони мають бути не меншими за попередні.';return;}
            var data=new URLSearchParams({action:'fbm43_save_meter',nonce:'<?php echo esc_js(wp_create_nonce('fbm43_meter')); ?>',period:$('fbm43-period').value,dp:dp,dc:dc,dt:number('fbm43-dt'),np:np,nc:nc,nt:number('fbm43-nt')});
            status.textContent=' Зберігаю…';
            fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:data.toString(),credentials:'same-origin'})
            .then(function(r){return r.json();}).then(function(r){
                if(r.success){
                    window.fbm43ReadingId=r.data.reading_id;
                    if(r.data.baseline){
                        status.textContent=' Початкові показники збережено без нарахування. Тепер різниця рахуватиметься з наступного внесення.';
                        window.location.reload();
                    } else {
                        $('fbm43-mark-paid').hidden=(Number(r.data.total)<=0);
                        status.textContent=' Показники збережено. Тепер можна позначити оплату.';
                    }
                } else status.textContent=' '+(r.data||'Не вдалося зберегти.');
            }).catch(function(){status.textContent=' Помилка з’єднання.';});
        });

        $('fbm43-mark-paid').addEventListener('click',function(){
            var readingId=window.fbm43ReadingId||<?php echo ($last && empty($last->paid_transaction_id)) ? (int)$last->id : 0; ?>;
            if(!readingId){$('fbm43-meter-status').textContent='Спочатку збережіть поточні показники.';return;}
            var button=this, status=$('fbm43-meter-status');
            if(!window.confirm('Додати суму за електроенергію до загальних витрат як сплачений платіж?'))return;
            button.disabled=true; status.textContent='Фіксую оплату…';
            var data=new URLSearchParams({action:'fbm43_mark_electricity_paid',nonce:'<?php echo esc_js(wp_create_nonce('fbm43_paid')); ?>',reading_id:readingId});
            fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:data.toString(),credentials:'same-origin'})
            .then(function(r){return r.json();}).then(function(r){
                if(r.success){button.hidden=true;status.textContent='Оплату додано до загальних витрат. Дата: '+r.data.date;}
                else{button.disabled=false;status.textContent=r.data||'Не вдалося позначити оплату.';}
            }).catch(function(){button.disabled=false;status.textContent='Помилка з’єднання.';});
        });
        calculate();
    })();
    </script>
    <?php
    return ob_get_clean();
});

function fbm43_save_meter() {
    if (!is_user_logged_in() || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'] ?? '')), 'fbm43_meter')) {
        wp_send_json_error('Помилка безпеки', 403);
    }
    global $wpdb;
    $keys = array('dp','dc','dt','np','nc','nt');
    $v = array();
    foreach ($keys as $key) $v[$key] = (float) str_replace(',', '.', sanitize_text_field(wp_unslash($_POST[$key] ?? '0')));
    if (min($v) < 0 || $v['dc'] < $v['dp'] || $v['nc'] < $v['np'] || $v['dc'] <= 0 || $v['nc'] <= 0) {
        wp_send_json_error('Поточні показники мають бути не меншими за попередні та більшими за нуль.');
    }
    $real_user = get_current_user_id();
    $owner = fbm43_owner($real_user);
    $table = $wpdb->prefix . 'fbm_electricity_readings';
    $previous_reading = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$table} WHERE user_id=%d ORDER BY id DESC LIMIT 1", $owner));
    $is_baseline = !$previous_reading;
    if ($is_baseline) {
        // The first day/night reading is a starting point, never a charge from zero.
        $v['dp'] = $v['dc'];
        $v['np'] = $v['nc'];
    }
    $day = $is_baseline ? 0 : round(($v['dc'] - $v['dp']) * $v['dt'], 2);
    $night = $is_baseline ? 0 : round(($v['nc'] - $v['np']) * $v['nt'], 2);
    $ok = $wpdb->insert($table, array(
        'user_id' => fbm43_owner($real_user),
        'actor_user_id' => $real_user,
        'period_label' => sanitize_text_field(wp_unslash($_POST['period'] ?? '')),
        'day_previous' => $v['dp'], 'day_current' => $v['dc'], 'day_tariff' => $v['dt'],
        'night_previous' => $v['np'], 'night_current' => $v['nc'], 'night_tariff' => $v['nt'],
        'day_total' => $day, 'night_total' => $night, 'total' => $day + $night,
        'created_at' => current_time('mysql')
    ));
    if (!$ok) wp_send_json_error('Не вдалося записати показники в базу даних.');
    wp_send_json_success(array('reading_id' => (int)$wpdb->insert_id, 'day' => $day, 'night' => $night, 'total' => $day + $night, 'baseline' => $is_baseline));
}
add_action('wp_ajax_fbm43_save_meter', 'fbm43_save_meter');

/* Replace the legacy single-rate electricity card inside the dashboard. */
add_filter('do_shortcode_tag', function($output, $tag) {
    if ($tag !== 'fbm_dashboard' || !is_user_logged_in()) return $output;
    if (!(int)get_option('fbm43_show_electricity', 1)) {
        $output = preg_replace('~<div class="fbm-card">\\s*<h3>⚡\\s*Електроенергія</h3>.*?(?=<!--\\s*ВОДОПОСТАЧАННЯ\\s*-->)~s', '', $output, 1);
    } else {
        $output = preg_replace('~<div class="fbm-card">\\s*<h3>⚡\\s*Електроенергія</h3>.*?(?=<!--\\s*ВОДОПОСТАЧАННЯ\\s*-->)~s', do_shortcode('[fbm_electricity_day_night]') . "\\n", $output, 1);
    }
    return $output;
}, 20, 2);

function fbm43_mark_electricity_paid() {
    if (!is_user_logged_in() || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'] ?? '')), 'fbm43_paid')) {
        wp_send_json_error('Помилка безпеки', 403);
    }
    global $wpdb;
    $reading_id = absint($_POST['reading_id'] ?? 0);
    $real_user = get_current_user_id();
    $owner = fbm43_owner($real_user);
    $table = $wpdb->prefix . 'fbm_electricity_readings';
    $reading = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d AND user_id=%d", $reading_id, $owner));
    if (!$reading) wp_send_json_error('Запис показників не знайдено.');
    if (!empty($reading->paid_transaction_id)) wp_send_json_error('Цей рахунок уже позначено як сплачений.');
    $amount = round((float)$reading->total, 2);
    if ($amount <= 0) wp_send_json_error('Сума оплати має бути більшою за нуль.');
    $date = current_time('mysql');
    $description = sprintf(
        'Електроенергія за %s. День: %s кВт·год × %s грн; ніч: %s кВт·год × %s грн.',
        $reading->period_label,
        number_format((float)$reading->day_current - (float)$reading->day_previous, 3, '.', ''),
        number_format((float)$reading->day_tariff, 4, '.', ''),
        number_format((float)$reading->night_current - (float)$reading->night_previous, 3, '.', ''),
        number_format((float)$reading->night_tariff, 4, '.', '')
    );
    $ok = $wpdb->insert($wpdb->prefix . 'fbm_transactions', array(
        'user_id' => $owner,
        'actor_user_id' => $real_user,
        'type' => 'expense',
        'amount' => $amount,
        'category' => 'Електроенергія',
        'description' => $description,
        'payment_method' => 'manual',
        'status' => 'completed',
        'created_at' => $date
    ));
    if (!$ok) wp_send_json_error('Не вдалося додати витрату до бюджету.');
    $transaction_id = (int)$wpdb->insert_id;
    $updated = $wpdb->update($table, array('paid_transaction_id' => $transaction_id, 'paid_at' => $date), array('id' => $reading_id, 'user_id' => $owner, 'paid_transaction_id' => 0));
    if (1 !== (int)$updated) {
        $wpdb->delete($wpdb->prefix . 'fbm_transactions', array('id' => $transaction_id));
        wp_send_json_error('Не вдалося зафіксувати статус оплати.');
    }
    wp_send_json_success(array('date' => mysql2date('d.m.Y', $date), 'transaction_id' => $transaction_id));
}
add_action('wp_ajax_fbm43_mark_electricity_paid', 'fbm43_mark_electricity_paid');
