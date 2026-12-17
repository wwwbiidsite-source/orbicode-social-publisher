<?php
if (!defined('ABSPATH')) exit;
function ocsp_menu(): void {
    add_menu_page('Social Publisher','Social Publisher','manage_options','ocsp','ocsp_admin','dashicons-share',58);
    foreach(['ocsp'=>'Огляд','ocsp-blog'=>'Блог','ocsp-services'=>'Послуги','ocsp-settings'=>'Налаштування','ocsp-log'=>'Журнал'] as $slug=>$label) add_submenu_page('ocsp',$label,$label,'manage_options',$slug,'ocsp_admin');
}
function ocsp_form(string $action,string $page): void {
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('ocsp_action');
    echo '<input type="hidden" name="action" value="ocsp_action"><input type="hidden" name="task" value="'.esc_attr($action).'"><input type="hidden" name="return" value="'.esc_attr($page).'">';
}
function ocsp_button(string $text): void { echo '<button class="button">'.esc_html($text).'</button></form>'; }
function ocsp_field(string $name,string $label,$value='',string $type='text'): void {
    printf('<p><label><strong>%s</strong><br><input class="regular-text" type="%s" name="%s" value="%s" %s></label></p>',esc_html($label),esc_attr($type),esc_attr($name),esc_attr((string)$value),$type==='password'?'autocomplete="new-password"':'');
}
function ocsp_check_field(string $name,string $label,bool $checked): void { printf('<p><label><input type="checkbox" name="%s" value="1" %s> %s</label></p>',esc_attr($name),checked($checked,true,false),esc_html($label)); }
function ocsp_preview_button(string $page,int $id): void {
    ocsp_form('preview_cover',$page);
    echo '<input type="hidden" name="id" value="'.esc_attr($id).'">';
    ocsp_button('Переглянути обкладинку');
}

function ocsp_admin(): void {
    if (!current_user_can('manage_options')) return;
    global $wpdb; $s=ocsp_settings(); $table=ocsp_table(); $page=sanitize_key($_GET['page']??'ocsp');
    echo '<style>
    .ocsp-admin {overflow-wrap:anywhere}
    .ocsp-admin :is(input,select,textarea,.button,code){box-sizing:border-box;max-width:calc(100% - 4px);white-space:normal;overflow-wrap:anywhere}
    .ocsp-admin .button{height:auto;line-height:1.5;padding:6px 10px}
    @media(max-width:600px){
        .ocsp-admin .widefat,.ocsp-admin tbody,.ocsp-admin tr,.ocsp-admin td{display:block;width:auto}
        .ocsp-admin thead{position:absolute;clip-path:inset(50%);width:1px;height:1px;overflow:hidden}
        .ocsp-admin tr{padding:8px;border-bottom:1px solid #ddd}
        .ocsp-admin td{padding:4px}
        .ocsp-admin .button{min-height:44px;margin:3px 0}
        .ocsp-admin input.regular-text{width:100%}
    }
    </style>';
    echo '<div class="wrap ocsp-admin"><h1>OrbiCode Social Publisher</h1><p>Facebook / Instagram — українська · LinkedIn — English</p>';
    $notice=get_transient('ocsp_notice_'.get_current_user_id()); if($notice!==false) { delete_transient('ocsp_notice_'.get_current_user_id()); echo '<div class="notice notice-info is-dismissible"><p>'.esc_html($notice).'</p></div>'; }
    if (!function_exists('pll_get_post_language')) echo '<div class="notice notice-warning"><p>Активуйте Polylang. Без нього публікація заблокована.</p></div>';
    if (in_array($page,['ocsp-settings','ocsp'],true)) {
        echo '<p>'.esc_html('Facebook: '.($s['fb_name']??'сторінку не підтверджено').' · Instagram: '.(!empty($s['ig_name'])?'@'.$s['ig_name']:'не підтверджено')).'</p>';
        if (get_option('ocsp_backup_012')) echo '<p>Резервну копію параметрів збережено.</p>';
        if (!empty($s['meta_expiry'])) echo '<p>'.esc_html('Доступ Meta до '.wp_date('d.m.Y H:i',$s['meta_expiry'])).'</p>';
        if (($s['meta_expiry']??PHP_INT_MAX)<time()+7*DAY_IN_SECONDS && !empty($s['meta_expiry']) || get_option('ocsp_invalid_fb') || get_option('ocsp_invalid_ig')) echo '<p><strong>Підключіть Meta повторно.</strong></p>';
    }
    if (in_array($page,['ocsp-blog','ocsp-services'],true)) {
        $key='ocsp_cover_'.get_current_user_id().'_'.$page;
        $sample=get_transient($key);
        if ($sample) {
            delete_transient($key);
            echo '<figure style="margin:16px 0"><a href="'.esc_url($sample['url']).'"><img width="324" height="405" style="max-width:100%;height:auto" src="'.esc_url($sample['url']).'" alt="'.esc_attr($sample['title']).'"></a><figcaption>Facebook та Instagram · 1080 × 1350 px</figcaption></figure>';
        }
    }
    if (in_array($page,['ocsp','ocsp-settings'],true) && !empty($s['li_expiry'])) {
        echo '<p>'.esc_html('LinkedIn · '.($s['li_name']??$s['li_id']).' · доступ до '.wp_date('d.m.Y H:i',$s['li_expiry'])).'</p>';
        if ($s['li_expiry']<time()+7*DAY_IN_SECONDS) echo '<p><strong>Перевірте поновлення доступу LinkedIn.</strong></p>';
    }
    if ($page==='ocsp-settings') {
        ocsp_form('release_check',$page);
        ocsp_button('Перевірити реліз GitHub');
        $choice=get_transient('ocsp_pages_'.get_current_user_id());
        if ($choice) {
            ocsp_form('choose_page',$page);
            echo '<label>Сторінка Facebook <select name="page_id" required><option value="">Оберіть сторінку</option>';
            foreach ($choice['pages'] as $item) {
                printf('<option value="%s" %s>%s</option>',esc_attr($item['id']),disabled($item['id']!=='111312870699462',true,false),esc_html($item['name'].' @'.$item['username']));
            }
            echo '</select></label> ';
            ocsp_button('Підтвердити підключення');
        }
        echo '<h2>Підключення Meta (Facebook / Instagram)</h2><p>Facebook — тільки сторінка компанії. Дозволена лише сторінка @orbicodeorg. Після входу виберіть її у списку. Для OAuth додайте в Meta цей Valid OAuth Redirect URI:</p><p><code>'.esc_html(ocsp_meta_callback_url()).'</code></p>';
        ocsp_form('meta_oauth',$page);

        ocsp_field('app_id','Meta App ID','1177378131434527');
        ocsp_field('app_secret','Meta App Secret','','password');
        ocsp_field('config_id','Configuration ID (для Facebook Login for Business; якщо потрібен)','1965825567727732');
        ocsp_check_field('include_ig','Також підключити прив’язаний Instagram',true);
        ocsp_button('Підключити через Meta');
        echo '<h3>Альтернативно: User Access Token</h3><p>Вставте користувацький токен з Graph API Explorer. Плагін сам отримає Page Access Token для обраної сторінки. Не використовуйте застарілі дозволи.</p>';
        ocsp_form('meta_import',$page);

        ocsp_field('user_token','Meta User Access Token','','password');
        ocsp_check_field('include_ig','Також підключити прив’язаний Instagram',true);
        ocsp_button('Отримати та зберегти Page Token');
        echo '<hr><details><summary><strong>LinkedIn · підключити профіль або сторінку</strong></summary>';
        echo '<p>У LinkedIn Developers додайте адресу повернення <code>'.esc_html(ocsp_li_redirect()).'</code></p>';
        echo '<p>Для профілю потрібні Share on LinkedIn та Sign In with LinkedIn using OpenID Connect. Для сторінки потрібні w_organization_social і rw_organization_admin. Після входу перевірте отримувача й увімкніть мережу нижче.</p>';
        ocsp_form('li_authorize',$page);
        ocsp_check_field('personal','Публікувати в особистому профілі LinkedIn',str_starts_with($s['li_id'],'urn:li:person:'));
        ocsp_field('company','Числовий ID компанії (лише для сторінки)');
        ocsp_field('client','Client ID');
        ocsp_field('secret','Client Secret','','password');
        ocsp_button('Підключити через LinkedIn');
        echo '</details><hr><h2>Розклад та ручні налаштування</h2>';
        ocsp_form('settings',$page);
        ocsp_check_field('active','Увімкнути автоматичні публікації',!empty($s['active']));
        echo '<p>Перший неопублікований запис буде надіслано на найближчому запуску Cron після збереження підключених акаунтів і ввімкнення автоматизації. Наступні — через 5 годин. Перша послуга — через 48 годин.</p>';
        ocsp_check_field('blog','Блог — раз на 5 годин',!empty($s['blog']));
        ocsp_check_field('service','Послуги — одна раз на 48 годин',!empty($s['service']));
        ocsp_field('meta_version','Версія Meta Graph API',$s['meta_version']);
        ocsp_field('linkedin_version','Версія LinkedIn API (YYYYMM)',$s['linkedin_version']);
        ocsp_field('fallback','ID резервного зображення з медіатеки',$s['fallback'],'number');
        foreach(ocsp_networks() as $n=>$label) {
            echo '<hr><h2>'.esc_html($label).'</h2>';
            ocsp_check_field($n.'_on','Увімкнути',!empty($s[$n.'_on']));
            ocsp_field($n.'_id',$n==='li'?'Author URN (urn:li:person:… або urn:li:organization:…)':($n==='fb'?'Facebook Page ID':'Instagram Business Account ID'),$s[$n.'_id']);
            ocsp_field($n.'_token','Access token (порожнє поле зберігає поточний токен)','','password');
            echo '<p>'.esc_html(ocsp_token($n,$s)!==''?'Токен задано.':'Токен відсутній.').'</p>';
            ocsp_check_field($n.'_clear','Видалити збережений токен',false);
        }
        submit_button('Зберегти'); echo '</form>';
        foreach(ocsp_networks() as $n=>$label) { ocsp_form('check',$page); echo '<input type="hidden" name="network" value="'.esc_attr($n).'">'; ocsp_button('Перевірити '.$label); }
        echo '<p>Токени можна задати в wp-config.php: OCSP_FB_TOKEN, OCSP_IG_TOKEN, OCSP_LI_TOKEN. Докладніше в README.</p>';
    } elseif($page==='ocsp-services') {
        if (wp_parse_url(home_url(),PHP_URL_HOST)==='orbicode.org') {
            ocsp_form('catalog',$page);
            ocsp_button('Додати відсутні послуги OrbiCode');
            ocsp_form('english',$page);
            ocsp_button('Заповнити порожні поля з перекладів Polylang');
            ocsp_form('preflight',$page);
            ocsp_button('Перевірити матеріали без публікації');
        }
        $preview=get_transient('ocsp_previews_'.get_current_user_id());
        if ($preview) {
            echo '<details><summary>Підготовлені зображення</summary><ul>';
            foreach ($preview as $source=>$url) echo '<li><a href="'.esc_url($url).'">'.esc_html(get_the_title($source)).'</a></li>';
            echo '</ul></details>';
        }
        $services=ocsp_services(); $edit=absint($_GET['edit']??0); $data=$services[$edit]??[];
        echo '<h2>Послуги</h2><table class="widefat striped"><thead><tr><th>Послуга</th><th>Активна</th><th>Дії</th></tr></thead><tbody>';
        foreach($services as $id=>$v) {
            echo '<tr><td>'.esc_html(get_the_title($id)?:('#'.$id)).'</td><td>'.(!empty($v['enabled'])?'Так':'Ні').'</td><td><a class="button" href="'.esc_url(add_query_arg(['page'=>$page,'edit'=>$id],admin_url('admin.php'))).'">Редагувати</a> ';
            if (!empty($v['enabled'])) ocsp_preview_button($page,(int)$id);
            echo '<small>'.esc_html(!empty($v['en_description']) && !empty($v['en_tags'])?'EN · заповнено':'EN · пропуск').'</small>';
            if(!empty($v['enabled'])) { ocsp_form('manual_service',$page); echo '<input type="hidden" name="id" value="'.esc_attr($id).'">'; ocsp_button('Опублікувати зараз'); }
            echo '</td></tr>';
        }
        echo '</tbody></table><h2>'.($edit?'Редагування':'Додати послугу').'</h2><p>Вкажіть ID української сторінки або CPT послуги. Англійська версія визначається через Polylang.</p>';
        ocsp_form('save_service',$page);
        ocsp_field('id','ID української сторінки',$edit?:'','number');
        ocsp_check_field('enabled','Активна',$edit?!empty($data['enabled']):true);
        foreach(['uk'=>'Українська (Facebook, Instagram)','en'=>'English (LinkedIn)'] as $lang=>$label) {
            echo '<h3>'.esc_html($label).'</h3><p><label>Опис<br><textarea class="large-text" rows="4" name="'.esc_attr($lang.'_description').'">'.esc_textarea($data[$lang.'_description']??'').'</textarea></label></p>';
            ocsp_field($lang.'_tags','Хештеги',$data[$lang.'_tags']??'');
        }
        ocsp_field('image','ID спільного зображення з медіатеки',$data['image']??0,'number');
        submit_button('Зберегти послугу'); echo '</form>';
    } elseif($page==='ocsp-blog') {
        $paged=max(1,absint($_GET['paged']??1));
        $q=new WP_Query(['post_type'=>'post','post_status'=>'publish','posts_per_page'=>30,'paged'=>$paged,'lang'=>!empty($s['li_on'])?'':'uk','orderby'=>['date'=>'ASC','ID'=>'ASC'],'has_password'=>false]);
        echo '<h2>Блог</h2><p>Опубліковані раніше записи можна позначити вручну. Публікація зараз надсилає пост до вибраної соцмережі.</p><table class="widefat striped"><thead><tr><th>Запис</th><th>Мова</th><th>Статус і дії</th></tr></thead><tbody>';
        foreach($q->posts as $p) {
            $id=$p->ID; $lang=function_exists('pll_get_post_language')?pll_get_post_language($id,'slug'):'';
            echo '<tr><td><a href="'.esc_url(get_edit_post_link($id)).'">'.esc_html($p->post_title).'</a></td><td>'.esc_html((string)$lang).'</td><td>';
            foreach(ocsp_networks() as $n=>$label) {
                if($lang!==ocsp_lang($n)) continue;
                $status=$wpdb->get_var($wpdb->prepare("SELECT status FROM %i WHERE job_key=%s",$table,ocsp_job_key('blog',$id,$n,ocsp_target($n,$s),'')));
                echo '<p><strong>'.esc_html($label).':</strong> '.esc_html(ocsp_status($status?:'pending')).'</p>';
                if(!$status && ocsp_ready($n,$s)) {
                    foreach(['manual_blog'=>'Опублікувати зараз','mark_blog'=>'Позначити опублікованим'] as $task=>$text) {
                        ocsp_form($task,$page); echo '<input type="hidden" name="id" value="'.esc_attr($id).'"><input type="hidden" name="network" value="'.esc_attr($n).'">'; ocsp_button($text);
                    }
                }
            }
            if ($lang==='uk' && !get_post_meta($id,'_ocsp_excluded',true)) ocsp_preview_button($page,(int)$id);
            ocsp_form('exclude',$page); echo '<input type="hidden" name="id" value="'.esc_attr($id).'">'; ocsp_button(get_post_meta($id,'_ocsp_excluded',true)?'Повернути в чергу':'Виключити');
            echo '</td></tr>';
        }
        echo '</tbody></table><p>'.wp_kses_post(paginate_links(['base'=>admin_url('admin.php?page=ocsp-blog&paged=%#%'),'total'=>max(1,$q->max_num_pages),'current'=>$paged])).'</p>';
    } elseif($page==='ocsp-log') {
        $paged=max(1,absint($_GET['paged']??1)); $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY id DESC LIMIT 50 OFFSET %d",$table,($paged-1)*50));
        echo '<h2>Журнал</h2><p>Невизначений статус або «Надсилання» після перерваного запуску: перевірте соцмережу перед будь-яким повтором.</p><table class="widefat striped"><thead><tr><th>Час</th><th>Матеріал</th><th>Мережа</th><th>Статус</th><th>Деталі / ID</th><th>Дії</th></tr></thead><tbody>';
        foreach($rows as $r) {
            echo '<tr><td>'.esc_html(get_date_from_gmt($r->updated)).'</td><td>'.esc_html(get_the_title($r->source_id)?:('#'.$r->source_id)).'</td><td>'.esc_html(ocsp_networks()[$r->network]??'').'</td><td>'.esc_html(ocsp_status($r->status)).'</td><td>'.esc_html($r->detail.' '.$r->remote_id).'</td><td>';
            $actions=$r->status==='failed'?['retry'=>'Повторити']: (in_array($r->status,['uncertain','sending'],true)?['resolve_yes'=>'Пост існує','resolve_no'=>'Посту немає (дозволити повтор)']:[]);
            foreach($actions as $task=>$label) { ocsp_form($task,$page); echo '<input type="hidden" name="id" value="'.esc_attr($r->id).'">'; ocsp_button($label); }
            echo '</td></tr>';
        }
        $total=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i",$table));
        echo '</tbody></table><p>'.wp_kses_post(paginate_links(['base'=>admin_url('admin.php?page=ocsp-log&paged=%#%'),'total'=>max(1,(int)ceil($total/50)),'current'=>$paged])).'</p>';
    } else {
        echo '<h2>'.(!empty($s['active'])?'Автоматизація увімкнена':'Автоматизація призупинена').'</h2>';
        foreach(ocsp_networks() as $n=>$label) {
            $status=ocsp_ready($n,$s)?(!empty($s[$n.'_name'])?'підключено':'налаштовано (доступ не підтверджено)'):'вимкнено або не налаштовано';
            if (get_option('ocsp_invalid_'.$n)) $status='токен недійсний';
            echo '<p><strong>'.esc_html($label).'</strong> — '.esc_html($status).'</p>';
        }
        foreach(ocsp_networks() as $n=>$label) if(ocsp_ready($n,$s)) {
            $next=(int)get_option(ocsp_due_key($n,$s),0);
            echo '<p>Блог — '.esc_html($label).': '.esc_html(empty($s['active'])||empty($s['blog'])?'пауза':($next>time()?wp_date('d.m.Y H:i',$next):'найближчий запуск Cron')).'</p>';
        }
        $next=(int)get_option('ocsp_due_service',0);
        echo '<p>Послуги: '.esc_html(empty($s['active'])||empty($s['service'])?'пауза':($next?wp_date('d.m.Y H:i',$next):'через 48 годин після старту')).'</p>';
        foreach(['blog'=>'Блог','service'=>'Послуги'] as $kind=>$label) { ocsp_form('next_'.$kind,$page); ocsp_button('Ручний запуск: '.$label); }
        echo '<p>'.esc_html('Активні послуги: '.count(array_filter(ocsp_services(),static fn($v)=>!empty($v['enabled'])))).'</p>';
        foreach (['fb','ig'] as $net) {
            $args=ocsp_blog_query($net,$s);
            $args['posts_per_page']=1;
            $q=new WP_Query($args);
            $done=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE network=%s AND target=%s AND kind='blog' AND status='published'",$table,$net,ocsp_target($net,$s)));
            echo '<p>'.esc_html(ocsp_networks()[$net].' · опубліковано: '.(int)$done.' · очікують: '.$q->found_posts).'</p>';
        }
        $events=0;
        foreach (_get_cron_array() as $hooks) $events+=count($hooks['ocsp_dispatch_tick']??[]);
        echo '<p>'.esc_html('Періодичних завдань Social Publisher: '.$events).'</p>';
        $tick=get_option('ocsp_heartbeat');
        echo '<p>'.esc_html('WP-Cron: '.($tick?wp_date('d.m.Y H:i:s',$tick):'очікуємо запуск').' · помилки: '.(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status IN ('failed','uncertain')",$table))).'</p>';
        $stats=$wpdb->get_results($wpdb->prepare("SELECT status,COUNT(*) AS count FROM %i GROUP BY status",$table));
        echo '<h2>Статистика</h2>'; foreach($stats as $v) echo '<p>'.esc_html(ocsp_status($v->status)).': '.esc_html($v->count).'</p>';
        echo '<p>Ручний запуск реально публікує матеріал у налаштовані мережі навіть коли автоматизацію призупинено.</p>';
    }
    echo '</div>';
}
function ocsp_status(string $s): string { return ['pending'=>'Очікує','sending'=>'Надсилання','published'=>'Опубліковано','failed'=>'Помилка','uncertain'=>'Потрібна перевірка'][$s]??$s; }
function ocsp_admin_action(): void {
    if(!current_user_can('manage_options')) wp_die('Недостатньо прав.',403);
    check_admin_referer('ocsp_action');
    $task=sanitize_key($_POST['task']??''); $page=sanitize_key($_POST['return']??'ocsp');
    $page=in_array($page,['ocsp','ocsp-blog','ocsp-services','ocsp-settings','ocsp-log'],true)?$page:'ocsp';
    $id=absint($_POST['id']??0); $n=sanitize_key($_POST['network']??'');
    $input=static fn($k)=>sanitize_text_field(wp_unslash($_POST[$k]??''));
    $message='Збережено.';
    if ($task==='li_authorize') {
        $r=ocsp_li_authorize($input('client'),$input('secret'),$input('company'),$input('personal')==='1');
        $message=$r->get_error_message();
    } elseif ($task==='preview_cover' && $id && current_user_can('edit_post',$id) && in_array($page,['ocsp-blog','ocsp-services'],true)) {
        $payload=ocsp_payload($page==='ocsp-blog'?'blog':'service',$id,'ig',ocsp_settings());
        $cover=is_wp_error($payload)?$payload:ocsp_cover($payload);
        if (is_wp_error($cover)) $message=$cover->get_error_message();
        else {
            set_transient('ocsp_cover_'.get_current_user_id().'_'.$page,['url'=>$cover['url'],'title'=>$payload['title']],300);
            $message='Попередній перегляд без публікації.';
        }
    } elseif ($task==='english') {
        $message='Знайдено англомовних послуг: '.ocsp_import_english().'. Наявні описи й теги збережено.';
    } elseif ($task==='release_check') {
        delete_transient('ocsp_github_release');
        $repo='https://github.com/wwwbiidsite-source/orbicode-social-publisher';
        $update=ocsp_update(false,['UpdateURI'=>$repo],plugin_basename(OCSP_FILE));
        $release=get_transient('ocsp_github_release');
        $message='GitHub: '.sanitize_text_field($release['tag_name']??'реліз недоступний').' · встановлено '.OCSP_VERSION;
        if ($update) {
            delete_site_transient('update_plugins');
            wp_update_plugins();
            $message.=' · перевірте список плагінів.';
        }
    } elseif ($task==='choose_page') {
        $r=ocsp_choose_page($input('page_id'));
        $message=is_wp_error($r)?$r->get_error_message():$r;
    } elseif(in_array($task,['meta_oauth','meta_import'],true)) {
        $s=ocsp_settings(); $selector='orbicodeorg'; $instagram=!empty($_POST['include_ig']);
        $r=$task==='meta_oauth'?ocsp_meta_authorize($s,$input('app_id'),$input('app_secret'),$input('config_id'),$selector,$instagram):ocsp_offer_pages($s,$input('user_token'),$instagram);
        $message=is_wp_error($r)?$r->get_error_message():$r;
    } elseif($task==='settings') {
        $s=ocsp_settings();
        foreach(['active','blog','service','fb_on','ig_on','li_on'] as $key) $s[$key]=empty($_POST[$key])?0:1;
        $s['fallback']=absint($_POST['fallback']??0);
        foreach(['meta_version','linkedin_version','fb_id','ig_id','li_id'] as $key) $s[$key]=$input($key);
        foreach(ocsp_networks() as $net=>$label) { if(!empty($_POST[$net.'_clear'])) $s[$net.'_token']=''; elseif($input($net.'_token')!=='') $s[$net.'_token']=$input($net.'_token'); }
        if(!preg_match('/^v\d{1,2}\.\d{1,2}$/D',$s['meta_version'])||!preg_match('/^\d{6}$/D',$s['linkedin_version'])) $message='Некоректна версія API. Налаштування не збережено.';
        else {
            $old=ocsp_settings();
            if ($old['li_id']!==$s['li_id'] || $old['li_token']!==$s['li_token'] || !empty($_POST['li_clear'])) {
                unset($s['li_name'],$s['li_expiry'],$s['li_auth'],$s['li_retry_after']);
                delete_option('ocsp_invalid_li');
                if (!empty($_POST['li_clear'])) $s['li_on']=0;
                if ($old['li_id']!==$s['li_id'] && $old['li_token']===$s['li_token']) $s['li_on']=0;
            }
            foreach (['fb','ig'] as $net) {
                if ($old[$net.'_id']!==$s[$net.'_id'] || $old[$net.'_token']!==$s[$net.'_token']) {
                    unset($s[$net.'_name'],$s['meta_expiry']);
                    delete_option('ocsp_invalid_'.$net);
                }
                if (!empty($_POST[$net.'_clear'])) $s[$net.'_on']=0;
            }
            ocsp_save($s);
        }
    } elseif ($task==='catalog' && wp_parse_url(home_url(),PHP_URL_HOST)==='orbicode.org') {
        $services=ocsp_services();
        $catalog=require __DIR__.'/catalog.php';
        foreach ($catalog as $source=>[$slug,$image,$tags,$description]) {
            $p=get_post($source);
            if (isset($services[$source]) || !$p || $p->post_type!=='service' || $p->post_name!==$slug ||
                $p->post_status!=='publish' || !current_user_can('edit_post',$source) ||
                !ocsp_is_language($source,'uk') || !wp_attachment_is_image($image)) continue;
            $services[$source]=['enabled'=>1,'image'=>$image,'uk_tags'=>$tags,'uk_description'=>$description,'en_tags'=>'','en_description'=>''];
        }
        update_option('ocsp_services',$services,false);
        $message='Послуг у списку: '.count(ocsp_services());
    } elseif ($task==='preflight') {
        $s=ocsp_settings();
        $sources=array_keys(array_filter(ocsp_services(),static fn($v)=>!empty($v['enabled'])));
        $next=ocsp_next_blog('fb',$s);
        if ($next) $sources[]=$next;
        $issues=[]; $preview=[];
        foreach ($sources as $index=>$source) {
            $kind=$source===$next?'blog':'service';
            $payload=ocsp_payload($kind,$source,'ig',$s);
            $media=is_wp_error($payload)?$payload:ocsp_cover($payload);
            if (!is_wp_error($media)) $preview[$source]=$media['url'];
            if (is_wp_error($media)) $issues[]='#'.$source.' '.$media->get_error_message();
        }
        set_transient('ocsp_previews_'.get_current_user_id(),$preview,600);
        $message=$issues?implode(' · ',$issues):'Тексти й JPEG підготовлено: '.count($sources).'. Без надсилання до Meta.';
    } elseif($task==='save_service') {
        $p=get_post($id);
        if(!$p||$p->post_type!=='service'||$p->post_status!=='publish'||!wp_attachment_is_image(absint($_POST['image']??0))||!ocsp_is_language($id,'uk')||!current_user_can('edit_post',$id)) $message='Вкажіть ID української сторінки послуги.';
        else { $services=ocsp_services(); $v=['enabled'=>empty($_POST['enabled'])?0:1,'image'=>absint($_POST['image']??0)]; foreach(['uk','en'] as $lang){$v[$lang.'_description']=sanitize_textarea_field(wp_unslash($_POST[$lang.'_description']??''));$v[$lang.'_tags']=$input($lang.'_tags');} $services[$id]=$v; update_option('ocsp_services',$services,false); }
    } elseif($task==='exclude') {
        if($id&&get_post_type($id)==='post'&&current_user_can('edit_post',$id)) { if(get_post_meta($id,'_ocsp_excluded',true)) delete_post_meta($id,'_ocsp_excluded'); else update_post_meta($id,'_ocsp_excluded',1); }
    } else {
        $s=ocsp_settings(); $result=null;
        if($task==='check'&&isset(ocsp_networks()[$n])) {
            $result=ocsp_check($n,$s);
            if (is_wp_error($result) && $result->get_error_code()==='expired') update_option('ocsp_invalid_'.$n,ocsp_target($n,$s),false);
        }
        elseif($task==='next_blog'||$task==='next_service') $result=ocsp_run($task==='next_blog'?'blog':'service',true);
        elseif($task==='manual_blog'&&$id&&isset(ocsp_networks()[$n])) $result=ocsp_run('blog',true,$id,$n);
        elseif($task==='manual_service'&&$id) $result=ocsp_run('service',true,$id);
        elseif($task==='mark_blog'&&$id&&isset(ocsp_networks()[$n])) $result=ocsp_lock(function() use($id,$n,$s){
            global $wpdb; if(!ocsp_ready($n,$s)||!ocsp_is_language($id,ocsp_lang($n))||get_post_type($id)!=='post') return new WP_Error('source','Некоректний матеріал.');
            $target=ocsp_target($n,$s); $ok=$wpdb->insert(ocsp_table(),['job_key'=>ocsp_job_key('blog',$id,$n,$target,''),'kind'=>'blog','source_id'=>$id,'network'=>$n,'target'=>$target,'status'=>'published','detail'=>'Позначено вручну','updated'=>gmdate('Y-m-d H:i:s')]);
            return $ok?'Позначено опублікованим.':new WP_Error('duplicate','Запис уже має статус.');
        });
        elseif(in_array($task,['retry','resolve_yes','resolve_no'],true)&&$id) $result=ocsp_lock(function() use($task,$id,$s){
            global $wpdb; $t=ocsp_table(); $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d",$t,$id));
            if(!$r) return new WP_Error('job','Завдання не знайдено.');
            if($task==='retry') {
                if($r->status!=='failed'||$r->target!==ocsp_target($r->network,$s)) return new WP_Error('job','Статус або акаунт змінився.');
                return ocsp_attempt($r->kind,(int)$r->source_id,$r->network,$s,$r->cycle,$id);
            }
            if(!in_array($r->status,['uncertain','sending'],true)) return new WP_Error('job','Статус не потребує підтвердження.');
            ocsp_job_update($id,$task==='resolve_yes'?'published':'failed','Підтверджено адміністратором'); return 'Статус оновлено.';
        });
        if(is_wp_error($result)) $message=$result->get_error_message();
        elseif(is_array($result)) { $parts=[]; foreach($result as $net=>$v) $parts[]=(ocsp_networks()[$net]??$net).': '.(is_wp_error($v)?$v->get_error_message():'Опубліковано'); $message=$parts?implode(' | ',$parts):'Немає доступних матеріалів.'; }
        elseif(is_string($result)) $message=$result;
    }
    set_transient('ocsp_notice_'.get_current_user_id(),$message,60);
    wp_safe_redirect(admin_url('admin.php?page='.$page)); exit;
}
