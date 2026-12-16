<?php
if (!defined('ABSPATH')) exit;

function ocsp_meta_scopes(bool $instagram): array {
    $scopes=['pages_show_list','pages_read_engagement','pages_manage_posts'];
    return $instagram?array_merge($scopes,['instagram_basic','instagram_content_publish']):$scopes;
}
function ocsp_meta_selector(string $value): string {
    $value=trim($value);
    if (preg_match('~^https?://(?:www\.)?facebook\.com/([A-Za-z0-9._-]+)/?$~iD',$value,$m)) $value=$m[1];
    $value=ltrim($value,'@');
    return preg_match('/^[A-Za-z0-9._-]{1,100}$/D',$value)?strtolower($value):'';
}
function ocsp_meta_page_matches(array $page,string $selector): bool {
    return ctype_digit($selector)?(string)($page['id']??'')===$selector:strtolower((string)($page['username']??''))===$selector;
}
function ocsp_meta_find_page(array $s,string $token,string $selector,bool $list=false) {
    $pages=[];
    if ($selector==='') return new WP_Error('page','Вкажіть точний ID або username сторінки компанії.');
    $after=''; $seen=[];
    for($i=0;$i<20;$i++) {
        $query=['fields'=>'id,name,username,access_token,tasks','limit'=>100];
        if($after!=='') $query['after']=$after;
        $r=ocsp_graph($s,'me/accounts?'.http_build_query($query,'','&',PHP_QUERY_RFC3986),$token);
        if(is_wp_error($r)) return $r;
        foreach(($r['data']['data']??[]) as $page) {
            if ($list && is_array($page)) {
                $pages[]=['id'=>(string)($page['id']??''),'name'=>(string)($page['name']??''),'username'=>(string)($page['username']??'')];
                continue;
            }
            if(!is_array($page)||!ocsp_meta_page_matches($page,$selector)) continue;
            if(!ctype_digit((string)($page['id']??''))||empty($page['access_token'])) return new WP_Error('page','Meta не повернула Page Access Token. Перевірте доступ до сторінки.');
            return $page;
        }
        if(empty($r['data']['paging']['next'])) break;
        $after=(string)($r['data']['paging']['cursors']['after']??'');
        if($after===''||isset($seen[$after])) break;
        $seen[$after]=true;
    }
    // A portfolio-assigned Page can be absent from /me/accounts even with granular grants.
    $company='111312870699462';
    if (in_array($selector,['orbicodeorg',$company],true) && !in_array($company,array_column($pages,'id'),true)) {
        $direct=ocsp_graph($s,$company.'?fields=id,name,username,access_token',$token);
        if (is_wp_error($direct)) return $direct;
        $item=$direct['data'];
        if ((string)($item['id']??'')===$company && strtolower($item['username']??'')==='orbicodeorg' && !empty($item['access_token'])) {
            if (!$list) return $item;
            $pages[]=['id'=>$company,'name'=>(string)($item['name']??''),'username'=>'orbicodeorg'];
        }
    }
    if ($list) return $pages;
    return new WP_Error('page','Сторінку не знайдено серед доступних. Перевірте username/ID, pages_show_list і чи надано доступ саме до цієї сторінки. Якщо username не повертається Meta, використайте числовий Page ID.');
}
function ocsp_meta_page_identity(array $s,string $token,string $id) {
    if(!ctype_digit($id)||$token==='') return new WP_Error('page','Потрібні числовий Facebook Page ID та Page Access Token.');
    $r=ocsp_graph($s,'me?fields=id,name,category,username',$token);
    if(is_wp_error($r)) return $r;
    $page=$r['data'];
    if($id!=='111312870699462'||strtolower($page['username']??'')!=='orbicodeorg'||(string)($page['id']??'')!==$id||!array_key_exists('category',$page)) return new WP_Error('page','Токен не належить зазначеній Facebook-сторінці. Особисті профілі не підтримуються.');
    return $page;
}
function ocsp_meta_resolve(array $s,string $user_token,string $selector,bool $instagram) {
    if($user_token==='') return new WP_Error('token','Вкажіть User Access Token.');
    $perms=ocsp_graph($s,'me/permissions?limit=100',$user_token);
    if(is_wp_error($perms)) return $perms;
    $granted=[];
    foreach(($perms['data']['data']??[]) as $p) if(($p['status']??'')==='granted') $granted[]=$p['permission']??'';
    $missing=array_diff(ocsp_meta_scopes($instagram),$granted);
    if($missing) return new WP_Error('permissions','Не надано дозволи: '.implode(', ',$missing).'. Повторіть авторизацію з потрібними дозволами.');
    $page=ocsp_meta_find_page($s,$user_token,$selector);
    if(is_wp_error($page)) return $page;
    $id=(string)$page['id']; $token=(string)$page['access_token'];
    $identity=ocsp_meta_page_identity($s,$token,$id);
    if(is_wp_error($identity)) return $identity;
    $ig='';
    if($instagram) {
        $r=ocsp_graph($s,$id.'?fields=instagram_business_account',$user_token);
        if(is_wp_error($r)) return $r;
        $ig=(string)($r['data']['instagram_business_account']['id']??'');
        if(!ctype_digit($ig)) return new WP_Error('instagram','До цієї Facebook-сторінки не прив’язано професійний Instagram. Прив’яжіть його або зніміть прапорець Instagram і підключіть лише Facebook.');
        $r=ocsp_graph($s,$ig.'?fields=id,username',$token);
        if(is_wp_error($r)) return $r;
        if(($r['data']['username']??'')!=='orbicode_org'||(string)($r['data']['id']??'')!==$ig) return new WP_Error('instagram','Не вдалося підтвердити Instagram ID.');
    }
    return ['fb_id'=>$id,'fb_token'=>$token,'ig_id'=>$ig,'name'=>(string)($identity['name']??$page['name']??'')];
}
function ocsp_meta_connect(array $s,string $token,string $selector,bool $instagram) {
    if(defined('OCSP_FB_TOKEN')||($instagram&&defined('OCSP_IG_TOKEN'))) return new WP_Error('constant','Токен задано константою у wp-config.php. Приберіть відповідну константу або використайте ручні налаштування.');
    $resolved=ocsp_meta_resolve($s,$token,$selector,$instagram);
    if(is_wp_error($resolved)) return $resolved;
    return ocsp_lock(function() use($s,$resolved,$instagram){
        $current=ocsp_settings();
        if($current['meta_version']!==$s['meta_version']) return new WP_Error('changed','Версію Meta API змінено під час підключення. Повторіть спробу.');
        $current['fb_id']=$resolved['fb_id']; $current['fb_token']=$resolved['fb_token']; $current['fb_on']=1;
        if($instagram) { $current['ig_id']=$resolved['ig_id']; $current['ig_token']=$resolved['fb_token']; $current['ig_on']=1; }
        elseif(!empty($current['ig_on']) && $s['fb_id']!==$resolved['fb_id']) { $current['ig_on']=0; }
        $current['fb_name']=sanitize_text_field($resolved['name']);
        if ($instagram) $current['ig_name']='orbicode_org';
        $current['meta_expiry']=$s['meta_expiry']??0;
        ocsp_save($current);
        delete_option('ocsp_invalid_fb');
        if ($instagram) delete_option('ocsp_invalid_ig');
        return 'Підключено Facebook-сторінку '.$resolved['name'].' ('.$resolved['fb_id'].')'.($instagram?' та Instagram ('.$resolved['ig_id'].')':'').'. Права запису остаточно підтверджуються реальною публікацією.';
    });
}
function ocsp_meta_callback_url(): string { return admin_url('admin-post.php?action=ocsp_meta_callback','https'); }
function ocsp_meta_authorize(array $s,string $app_id,string $secret,string $config,string $selector,bool $instagram) {
    if(!ctype_digit($app_id)||$secret===''||($config!==''&&!ctype_digit($config))||$selector==='') return new WP_Error('oauth','Вкажіть App ID, App Secret, точну сторінку та, за потреби, числовий Configuration ID.');
    if(!preg_match('/^v\d{1,2}\.\d{1,2}$/D',$s['meta_version'])) return new WP_Error('version','Некоректна версія Meta API.');
    if(!is_ssl()) return new WP_Error('https','Для OAuth відкрийте адмінку через HTTPS.');
    $state=wp_generate_password(48,false,false);
    $redirect=ocsp_meta_callback_url();
    set_transient('ocsp_oauth_'.get_current_user_id(),['state'=>$state,'app_id'=>$app_id,'secret'=>ocsp_seal($secret),'version'=>$s['meta_version'],'redirect'=>$redirect,'selector'=>$selector,'instagram'=>$instagram],10*MINUTE_IN_SECONDS);
    $args=['client_id'=>$app_id,'redirect_uri'=>$redirect,'state'=>$state,'response_type'=>'code'];
    if($config!=='') { $args['config_id']=$config; $args['override_default_response_type']='true'; }
    else { $args['scope']=implode(',',ocsp_meta_scopes($instagram)); $args['auth_type']='rerequest'; }
    wp_redirect('https://www.facebook.com/'.$s['meta_version'].'/dialog/oauth?'.http_build_query($args,'','&',PHP_QUERY_RFC3986)); exit;
}
function ocsp_meta_exchange(array $s,array $params) {
    // Server-to-server only. Never emit the request URL, credentials or response body.
    $url='https://graph.facebook.com/'.$s['meta_version'].'/oauth/access_token?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
    $r=wp_safe_remote_request($url,['method'=>'GET','timeout'=>25,'redirection'=>0,'headers'=>['Accept'=>'application/json']]);
    if(is_wp_error($r)) return new WP_Error('oauth','Не вдалося з’єднатися з Meta для обміну токена.');
    $body=json_decode(wp_remote_retrieve_body($r),true);
    if(wp_remote_retrieve_response_code($r)!==200||empty($body['access_token'])||!is_string($body['access_token'])) return new WP_Error('oauth','Meta відхилила обмін токена (HTTP '.(int)wp_remote_retrieve_response_code($r).', code '.absint($body['error']['code']??0).'). Перевірте App ID, App Secret та точний Redirect URI.');
    return $body['access_token'];
}
function ocsp_meta_callback(): void {
    if(!current_user_can('manage_options')) wp_die('Недостатньо прав.',403);
    $key='ocsp_oauth_'.get_current_user_id(); $session=get_transient($key);
    $state=sanitize_text_field(wp_unslash($_GET['state']??''));
    if(!is_array($session)||$state===''||!hash_equals($session['state'],$state)) wp_die('Недійсний або прострочений OAuth state. Почніть підключення заново.',403);
    delete_transient($key);
    $session['secret']=ocsp_open($session['secret']);
    $s=ocsp_settings(); $code=sanitize_text_field(wp_unslash($_GET['code']??''));
    if($code===''||$s['meta_version']!==$session['version']) $r=new WP_Error('oauth','Авторизацію скасовано або налаштування змінилися. Повторіть підключення.');
    else {
        $r=ocsp_meta_exchange($s,['client_id'=>$session['app_id'],'client_secret'=>$session['secret'],'redirect_uri'=>$session['redirect'],'code'=>$code]);
        if(!is_wp_error($r)) {
            $r=ocsp_meta_exchange($s,['grant_type'=>'fb_exchange_token','client_id'=>$session['app_id'],'client_secret'=>$session['secret'],'fb_exchange_token'=>$r]);
            if(!is_wp_error($r)) $r=ocsp_offer_pages($s,$r,$session['instagram'],$session);
        }
    }
    set_transient('ocsp_notice_'.get_current_user_id(),is_wp_error($r)?$r->get_error_message():$r,120);
    wp_safe_redirect(admin_url('admin.php?page=ocsp-settings')); exit;
}

function ocsp_offer_pages(array $s,string $token,bool $instagram,array $session=[]) {
    $pages=ocsp_meta_find_page($s,$token,'orbicodeorg',true);
    if (is_wp_error($pages)) return $pages;
    if (!$pages) return new WP_Error('page','Meta не надала доступу до сторінок. Дозвольте доступ до orbicodeorg.');
    $expires=0;
    if ($session) {
        $debug=ocsp_graph($s,'debug_token?input_token='.rawurlencode($token),$session['app_id'].'|'.$session['secret']);
        if (!is_wp_error($debug)) {
            $info=$debug['data']['data']??[];
            if (empty($info['is_valid'])) return new WP_Error('expired','Недійсна авторизація Meta.');
            $expires=(int)($info['data_access_expires_at']??0);
        }
    }
    set_transient('ocsp_pages_'.get_current_user_id(),[
        'pages'=>$pages,'token'=>ocsp_seal($token),'instagram'=>$instagram,'expires'=>$expires,
        'app'=>$session['app_id']??'','secret'=>ocsp_seal($session['secret']??''),
    ],600);
    return 'Виберіть сторінку компанії протягом 10 хвилин.';
}
function ocsp_choose_page(string $id) {
    $key='ocsp_pages_'.get_current_user_id();
    $choice=get_transient($key);
    if (!$choice || $id!=='111312870699462' || !in_array($id,array_column($choice['pages'],'id'),true)) return new WP_Error('page','Почніть підключення orbicodeorg заново.');
    delete_transient($key);
    $s=ocsp_settings();
    $s['meta_expiry']=$choice['expires'];
    $token=ocsp_open($choice['token']);
    if ($choice['app']) {
        $page=ocsp_meta_find_page($s,$token,$id);
        if (is_wp_error($page)) return $page;
        $debug=ocsp_graph($s,'debug_token?input_token='.rawurlencode($page['access_token']),$choice['app'].'|'.ocsp_open($choice['secret']));
        if (!is_wp_error($debug)) {
            $info=$debug['data']['data']??[];
            if (empty($info['is_valid'])) return new WP_Error('expired','Потрібна повторна авторизація.');
            $limits=array_filter([$choice['expires'],(int)($info['expires_at']??0),(int)($info['data_access_expires_at']??0)]);
            $s['meta_expiry']=$limits?min($limits):0;
        }
    }
    return ocsp_meta_connect($s,$token,$id,$choice['instagram']);
}
