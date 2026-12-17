<?php
if (!defined('ABSPATH')) exit;

function ocsp_li_redirect(): string {
    return admin_url('admin-post.php?action=ocsp_li_callback','https');
}

function ocsp_li_granted(array $data,string $target): bool {
    if (!preg_match('/^urn:li:organization:[1-9]\d*$/D',$target)) return false;
    foreach ($data['elements']??[] as $group) {
        foreach ($group['elements']??[] as $grant) {
            if (($grant['organization']??'')!==$target || !isset($grant['status']['com.linkedin.organization.Approved'])) continue;
            foreach ($grant['action']??[] as $action) {
                if (($action['actionType']??'')==='ORGANIC_SHARE_CREATE') return true;
            }
        }
    }
    return false;
}

function ocsp_li_scope(bool $personal): string {
    return $personal?'openid profile w_member_social':'w_organization_social rw_organization_admin';
}

function ocsp_li_member(string $token) {
    $r=ocsp_request('https://api.linkedin.com/v2/userinfo',$token);
    if (is_wp_error($r)) return $r;
    $sub=$r['data']['sub']??'';
    if (!is_string($sub) || !preg_match('/^[a-zA-Z0-9_-]+$/D',$sub)) return new WP_Error('li_identity','LinkedIn не підтвердив ID профілю.');
    return ['target'=>'urn:li:person:'.$sub,'name'=>(string)($r['data']['name']??'')];
}

function ocsp_li_check(string $token,string $target,string $version) {
    if (str_starts_with($target,'urn:li:person:')) {
        $member=ocsp_li_member($token);
        if (is_wp_error($member)) return $member;
        if ($member['target']!==$target) return new WP_Error('li_identity','Токен LinkedIn належить іншому профілю.');
        return 'LinkedIn підтвердив особистий профіль.';
    }
    if (!preg_match('/^urn:li:organization:[1-9]\d*$/D',$target) || !preg_match('/^\d{6}$/D',$version)) {
        return new WP_Error('li_target','Вкажіть числовий ID сторінки компанії та версію API.');
    }
    $url='https://api.linkedin.com/rest/organizationAuthorizations?bq=authorizationActionsAndImpersonator&authorizationActions=List((authorizationAction:(organizationContentAuthorizationAction:(actionType:ORGANIC_SHARE_CREATE))))';
    $response=ocsp_request($url,$token,'GET',null,['LinkedIn-Version'=>$version,'X-Restli-Protocol-Version'=>'2.0.0']);
    if (is_wp_error($response)) return $response;
    if (!ocsp_li_granted($response['data'],$target)) return new WP_Error('li_role','LinkedIn не підтвердив право публікації на цій сторінці.');
    return 'LinkedIn підтвердив доступ до публікацій компанії.';
}

function ocsp_li_authorize(string $client,string $secret,string $company,bool $personal=false) {
    if (!is_ssl() || !preg_match('/^[a-z0-9_-]+$/iD',$client) || !$secret || (!$personal && !preg_match('/^[1-9]\d*$/D',$company)) || defined('OCSP_LI_TOKEN')) {
        return new WP_Error('li_config','Перевірте HTTPS, Client ID, Client Secret, ID компанії (для сторінки) та відсутність OCSP_LI_TOKEN.');
    }
    $state=wp_generate_password(48,false,false);
    $session=['state'=>$state,'client'=>$client,'secret'=>ocsp_seal($secret),'personal'=>$personal,'target'=>$personal?'':'urn:li:organization:'.$company];
    set_transient('ocsp_li_auth_'.get_current_user_id(),$session,600);
    $params=['response_type'=>'code','client_id'=>$client,'redirect_uri'=>ocsp_li_redirect(),'state'=>$state,'scope'=>ocsp_li_scope($personal)];
    wp_redirect('https://www.linkedin.com/oauth/v2/authorization?'.http_build_query($params,'','&',PHP_QUERY_RFC3986));
    exit;
}

function ocsp_li_exchange(array $auth,array $grant) {
    $body=$grant+['client_id'=>$auth['client'],'client_secret'=>ocsp_open($auth['secret'])];
    $r=wp_safe_remote_post('https://www.linkedin.com/oauth/v2/accessToken',['timeout'=>20,'redirection'=>0,'body'=>$body]);
    if (is_wp_error($r)) return new WP_Error('transport','Немає відповіді LinkedIn.');
    $result=json_decode(wp_remote_retrieve_body($r),true);
    if (wp_remote_retrieve_response_code($r)!==200 || empty($result['access_token']) || empty($result['expires_in'])) {
        return new WP_Error('li_oauth','LinkedIn відхилив обмін токена. Перевірте дозволи й адресу перенаправлення.');
    }
    if (isset($result['scope']) && array_diff(explode(' ',ocsp_li_scope(!empty($auth['personal']))),preg_split('/[ ,]+/',(string)$result['scope']))) {
        return new WP_Error('li_scope','LinkedIn не надав усіх запитаних дозволів.');
    }
    return $result;
}

function ocsp_li_store(array $auth,array $result,array $s): array {
    $s['li_token']=ocsp_seal($result['access_token']);
    $s['li_expiry']=time()+absint($result['expires_in']);
    $s['li_id']=$auth['target'];
    $s['li_name']=$auth['name']??$auth['target'];
    if (!empty($result['refresh_token'])) $auth['refresh']=ocsp_seal($result['refresh_token']);
    unset($auth['state']);
    $s['li_auth']=!empty($auth['refresh'])?$auth:[];
    unset($s['li_retry_after']);
    update_option('ocsp_settings',ocsp_protect($s),false);
    delete_option('ocsp_invalid_li');
    return $s;
}

// Only partner applications with an issued refresh token can renew unattended.
function ocsp_li_renew(array $s): array {
    $auth=$s['li_auth']??[];
    if (empty($s['li_on']) || empty($auth['refresh']) || defined('OCSP_LI_TOKEN') ||
        $auth['target']!==$s['li_id'] || $s['li_expiry']>time()+DAY_IN_SECONDS || ($s['li_retry_after']??0)>time()) return $s;
    $result=ocsp_li_exchange($auth,['grant_type'=>'refresh_token','refresh_token'=>ocsp_open($auth['refresh'])]);
    if (is_wp_error($result)) {
        $s['li_retry_after']=time()+6*HOUR_IN_SECONDS;
        update_option('ocsp_settings',ocsp_protect($s),false);
        return $s;
    }
    return ocsp_li_store($auth,$result,$s);
}

function ocsp_li_callback(): void {
    if (!current_user_can('manage_options')) wp_die('Недостатньо прав.',403);
    $key='ocsp_li_auth_'.get_current_user_id();
    $auth=get_transient($key);
    $state=sanitize_text_field(wp_unslash($_GET['state']??''));
    if (!$auth || !$state || !hash_equals($auth['state'],$state)) wp_die('Недійсний запит OAuth.',403);
    delete_transient($key);
    $code=sanitize_text_field(wp_unslash($_GET['code']??''));
    $result=$code?ocsp_li_exchange($auth,['grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>ocsp_li_redirect()]):new WP_Error('cancel','Вхід скасовано.');
    if (!is_wp_error($result)) {
        if (!empty($auth['personal'])) {
            $verified=ocsp_li_member($result['access_token']);
            if (!is_wp_error($verified)) {
                $auth['target']=$verified['target'];
                $auth['name']=sanitize_text_field($verified['name']) ?: $auth['target'];
            }
        } else {
            $verified=ocsp_li_check($result['access_token'],$auth['target'],ocsp_settings()['linkedin_version']);
        }
        $result=is_wp_error($verified)?$verified:ocsp_lock(function() use($auth,$result) {
            $s=ocsp_settings();
            if ($s['li_id']!==$auth['target']) $s['li_on']=0;
            ocsp_li_store($auth,$result,$s);
            return 'Доступ LinkedIn підтверджено. Перевірте отримувача й увімкніть LinkedIn для запуску.';
        });
    }
    set_transient('ocsp_notice_'.get_current_user_id(),is_wp_error($result)?$result->get_error_message():$result,90);
    wp_safe_redirect(admin_url('admin.php?page=ocsp-settings'));
    exit;
}
