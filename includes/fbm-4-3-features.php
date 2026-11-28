<?php
if (!defined('ABSPATH')) exit;

/* Admin-configurable share page */
add_action('admin_menu', function () {
 add_menu_page('Family Budget','Family Budget','manage_options','fbm43-share','fbm43_share_admin','dashicons-groups',58);
 add_submenu_page('fbm43-share','Поділитися','Поділитися','manage_options','fbm43-share','fbm43_share_admin');
});
function fbm43_share_admin() {
 if (!current_user_can('manage_options')) return;
 if (isset($_POST['fbm43_save']) && check_admin_referer('fbm43_save')) {
  update_option('fbm43_share_title',sanitize_text_field(wp_unslash($_POST['title']??'')));
  update_option('fbm43_share_text',sanitize_textarea_field(wp_unslash($_POST['body']??'')));
  update_option('fbm43_share_url',esc_url_raw(wp_unslash($_POST['url']??'')));
  update_option('fbm43_share_image',esc_url_raw(wp_unslash($_POST['image']??'')));
  echo '<div class="notice notice-success"><p>Збережено.</p></div>';
 }
 ?>
 <div class="wrap"><h1>Сторінка «Поділитися»</h1><form method="post"><?php wp_nonce_field('fbm43_save'); ?>
 <table class="form-table">
 <tr><th>Заголовок</th><td><input class="regular-text" name="title" value="<?php echo esc_attr(get_option('fbm43_share_title','Family Budget')); ?>"></td></tr>
 <tr><th>Текст</th><td><textarea class="large-text" name="body" rows="4"><?php echo esc_textarea(get_option('fbm43_share_text','Сімейний бюджет разом.')); ?></textarea></td></tr>
 <tr><th>Посилання</th><td><input class="regular-text" type="url" name="url" value="<?php echo esc_attr(get_option('fbm43_share_url',home_url('/'))); ?>"></td></tr>
 <tr><th>Фото / банер URL</th><td><input class="regular-text" type="url" name="image" value="<?php echo esc_attr(get_option('fbm43_share_image','')); ?>"><p>Завантажте банер у Медіафайли та вставте URL.</p></td></tr>
 </table><?php submit_button('Зберегти'); ?><input type="hidden" name="fbm43_save" value="1"></form><p>Шорткод: <code>[fbm_share]</code></p></div><?php
}
add_shortcode('fbm_share',function(){
 $t=get_option('fbm43_share_title','Family Budget'); $b=get_option('fbm43_share_text','Сімейний бюджет разом.');
 $u=get_option('fbm43_share_url',home_url('/')); $im=get_option('fbm43_share_image','');
 $msg=rawurlencode($t.' — '.$b.' '.$u); $url=rawurlencode($u);
 $o='<div class="fbm43-share" style="padding:18px;text-align:center">';
 if($im)$o.='<img style="max-width:100%;height:auto" src="'.esc_url($im).'" alt="">';
 $o.='<h2>'.esc_html($t).'</h2><p>'.nl2br(esc_html($b)).'</p><p>';
 $o.='<a target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u='.$url.'">Facebook</a>　';
 $o.='<a href="viber://forward?text='.$msg.'">Viber</a>　';
 $o.='<a target="_blank" rel="noopener" href="https://t.me/share/url?url='.$url.'&text='.rawurlencode($t.' — '.$b).'">Telegram</a></p></div>';
 return $o;
});

/* Database additions: actor attribution and independent day/night meter history */
function fbm43_schema() {
 global $wpdb;
 $tx=$wpdb->prefix.'fbm_transactions';
 if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$tx))===$tx){
  $cols=$wpdb->get_col("SHOW COLUMNS FROM {$tx}",0);
  if(!in_array('actor_user_id',$cols,true))$wpdb->query("ALTER TABLE {$tx} ADD actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER user_id");
 }
 require_once ABSPATH.'wp-admin/includes/upgrade.php';
 $table=$wpdb->prefix.'fbm_electricity_readings'; $c=$wpdb->get_charset_collate();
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
 PRIMARY KEY  (id), KEY user_id (user_id)
 ) {$c};");
}
add_action('init','fbm43_schema',25);
function fbm43_owner($id){return function_exists('fbm_get_budget_owner_id')?(int)fbm_get_budget_owner_id($id):(int)$id;}

/* Day/night meter shortcode: [fbm_electricity_day_night] */
add_shortcode('fbm_electricity_day_night',function(){
 if(!is_user_logged_in())return '<p>Увійдіть для внесення показників.</p>';
 global $wpdb; $owner=fbm43_owner(get_current_user_id());
 $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}fbm_electricity_readings WHERE user_id=%d ORDER BY id DESC LIMIT 12",$owner));
 ob_start(); ?>
 <div class="fbm43-meter"><h3>Електроенергія — день / ніч</h3>
 <form id="fbm43-meter-form"><input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('fbm43_meter')); ?>">
 <label>Період <input name="period" placeholder="Місяць / рік"></label>
 <fieldset><legend>День</legend>Попередній <input required type="number" min="0" step=".001" name="dp"> Поточний <input required type="number" min="0" step=".001" name="dc"> Тариф <input required type="number" min="0" step=".0001" name="dt"></fieldset>
 <fieldset><legend>Ніч</legend>Попередній <input required type="number" min="0" step=".001" name="np"> Поточний <input required type="number" min="0" step=".001" name="nc"> Тариф <input required type="number" min="0" step=".0001" name="nt"></fieldset>
 <p id="fbm43-meter-calc">Вкажіть показники.</p><button>Зберегти показники</button><span id="fbm43-meter-result"></span></form>
 <?php if($rows):?><h4>Історія</h4><table><tr><th>Період</th><th>День</th><th>Ніч</th><th>Разом</th><th>Автор</th></tr>
 <?php foreach($rows as $r):$u=get_userdata((int)$r->actor_user_id);?><tr><td><?php echo esc_html($r->period_label?:$r->created_at);?></td><td><?php echo esc_html($r->day_total);?></td><td><?php echo esc_html($r->night_total);?></td><td><?php echo esc_html($r->total);?></td><td><?php echo esc_html($u?$u->display_name:'—');?></td></tr><?php endforeach;?></table><?php endif;?></div>
 <script>(function(){var f=document.getElementById('fbm43-meter-form');if(!f)return;function vals(){var d=new FormData(f),v={};d.forEach((x,k)=>v[k]=x);return v;}function calc(){var v=vals(),a=(+v.dc-+v.dp)*+v.dt,b=(+v.nc-+v.np)*+v.nt;document.getElementById('fbm43-meter-calc').textContent='День: '+a.toFixed(2)+' грн · Ніч: '+b.toFixed(2)+' грн · Разом: '+(a+b).toFixed(2)+' грн';}f.addEventListener('input',calc);f.addEventListener('submit',function(e){e.preventDefault();var d=new FormData(f);d.append('action','fbm43_save_meter');fetch('<?php echo esc_url(admin_url('admin-ajax.php'));?>',{method:'POST',body:d,credentials:'same-origin'}).then(r=>r.json()).then(r=>document.getElementById('fbm43-meter-result').textContent=r.success?' Збережено. Оновіть сторінку.':' '+(r.data||'Помилка')).catch(()=>document.getElementById('fbm43-meter-result').textContent=' Помилка мережі');});})();</script>
 <?php return ob_get_clean();
});
function fbm43_save_meter(){
 if(!is_user_logged_in()||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce']??'')),'fbm43_meter'))wp_send_json_error('Помилка безпеки',403);
 global $wpdb;$v=[];foreach(['dp','dc','dt','np','nc','nt'] as $k)$v[$k]=(float)($_POST[$k]??0);
 if(min($v)<0||$v['dc']<$v['dp']||$v['nc']<$v['np'])wp_send_json_error('Поточні показники не можуть бути меншими за попередні.');
 $d=round(($v['dc']-$v['dp'])*$v['dt'],2);$n=round(($v['nc']-$v['np'])*$v['nt'],2);
 $ok=$wpdb->insert($wpdb->prefix.'fbm_electricity_readings',['user_id'=>fbm43_owner(get_current_user_id()),'actor_user_id'=>get_current_user_id(),'period_label'=>sanitize_text_field(wp_unslash($_POST['period']??'')),'day_previous'=>$v['dp'],'day_current'=>$v['dc'],'day_tariff'=>$v['dt'],'night_previous'=>$v['np'],'night_current'=>$v['nc'],'night_tariff'=>$v['nt'],'day_total'=>$d,'night_total'=>$n,'total'=>$d+$n,'created_at'=>current_time('mysql')]);
 if(!$ok)wp_send_json_error('Не вдалося зберегти.');wp_send_json_success(['day'=>$d,'night'=>$n,'total'=>$d+$n]);
}
add_action('wp_ajax_fbm43_save_meter','fbm43_save_meter');

/* Voice input is browser-native; user reviews parsed fields before saving. */
add_action('wp_footer',function(){
 if(!is_user_logged_in())return;global $post;
 if(!$post||(!has_shortcode($post->post_content,'fbm_dashboard')&&!has_shortcode($post->post_content,'fbm_settings')))return;
 ?>
 <div id="fbm43-voice" style="margin:16px 0;padding:14px;border:2px solid #2777bd;border-radius:12px;background:#f3f8ff">
 <button type="button" id="fbm43-listen">🎙️ Додати голосом</button><span id="fbm43-status">Наприклад: «витрата 350 категорія продукти опис покупки»</span>
 <div id="fbm43-fields" hidden><select id="fbm43-type"><option value="expense">Витрата</option><option value="income">Дохід</option></select><input id="fbm43-amount" type="number" step=".01" placeholder="Сума"><input id="fbm43-category" placeholder="Категорія"><input id="fbm43-description" placeholder="Опис"><button type="button" id="fbm43-confirm">Підтвердити</button></div></div>
 <script>(function(){var e=document.getElementById('fbm43-voice'),b=document.getElementById('fbm43-listen'),s=document.getElementById('fbm43-status'),f=document.getElementById('fbm43-fields');if(!e)return;var API=window.SpeechRecognition||window.webkitSpeechRecognition;if(!API){b.disabled=true;s.textContent='Цей браузер не підтримує голосове введення.';return;}b.onclick=function(){var r=new API();r.lang=(document.documentElement.lang||'uk').startsWith('en')?'en-US':'uk-UA';s.textContent='Слухаю…';r.onresult=function(ev){var t=ev.results[0][0].transcript,low=t.toLowerCase(),m=low.match(/[0-9]+(?:[.,][0-9]+)?/),c=(t.match(/категорія\\s+([^,.;]+)/i)||[])[1]||'Інше',d=(t.match(/опис\\s+(.+)/i)||[])[1]||t;document.getElementById('fbm43-type').value=/дохід|зарплата|income|salary/i.test(t)?'income':'expense';document.getElementById('fbm43-amount').value=m?m[0].replace(',','.'):'';document.getElementById('fbm43-category').value=c.trim();document.getElementById('fbm43-description').value=d;f.hidden=false;s.textContent='Перевірте поля та підтвердіть.';};r.onerror=function(){s.textContent='Не вдалося розпізнати. Спробуйте ще раз.';};r.start();};document.getElementById('fbm43-confirm').onclick=function(){var d=new URLSearchParams({action:'fbm43_voice_save',nonce:'<?php echo esc_js(wp_create_nonce('fbm43_voice'));?>',type:document.getElementById('fbm43-type').value,amount:document.getElementById('fbm43-amount').value,category:document.getElementById('fbm43-category').value,description:document.getElementById('fbm43-description').value});fetch('<?php echo esc_url(admin_url('admin-ajax.php'));?>',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:d,credentials:'same-origin'}).then(r=>r.json()).then(x=>s.textContent=x.success?'Додано. Оновіть сторінку для оновлення балансу.':(x.data||'Помилка')).catch(()=>s.textContent='Помилка мережі');};})();</script>
 <?php
},40);
function fbm43_voice_save(){
 if(!is_user_logged_in()||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce']??'')),'fbm43_voice'))wp_send_json_error('Помилка безпеки',403);
 global $wpdb;$type=sanitize_key(wp_unslash($_POST['type']??''));$amount=(float)($_POST['amount']??0);$cat=sanitize_text_field(wp_unslash($_POST['category']??''));$desc=sanitize_textarea_field(wp_unslash($_POST['description']??''));
 if(!in_array($type,['income','expense'],true)||$amount<=0||!$cat)wp_send_json_error('Перевірте тип, суму та категорію.');
 $owner=fbm43_owner(get_current_user_id());$ct=$wpdb->prefix.'fbm_categories';
 if(!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$ct} WHERE user_id=%d AND name=%s AND type=%s",$owner,$cat,$type)))$wpdb->insert($ct,['user_id'=>$owner,'name'=>$cat,'type'=>$type,'is_default'=>0]);
 $ok=$wpdb->insert($wpdb->prefix.'fbm_transactions',['user_id'=>$owner,'actor_user_id'=>get_current_user_id(),'type'=>$type,'amount'=>$amount,'category'=>$cat,'description'=>$desc,'status'=>'completed','created_at'=>current_time('mysql')]);
 if(!$ok)wp_send_json_error('Не вдалося зберегти операцію.');wp_send_json_success();
}
add_action('wp_ajax_fbm43_voice_save','fbm43_voice_save');
