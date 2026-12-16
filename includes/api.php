<?php
if (!defined('ABSPATH')) exit;
/** Never store response bodies, tokens or raw transport error messages. */
function ocsp_request(string $url,string $token,string $method='GET',$body=null,array $headers=[],bool $publishes=false) {
    $args=['method'=>$method,'timeout'=>25,'redirection'=>0,'headers'=>array_merge(['Authorization'=>'Bearer '.$token,'Accept'=>'application/json'],$headers)];
    if ($body!==null) $args['body']=$body;
    $r=wp_safe_remote_request($url,$args);
    if (is_wp_error($r)) return new WP_Error($publishes?'uncertain':'transport',$publishes?'Відповідь API не отримано. Перевірте соцмережу перед повтором.':'Не вдалося з’єднатися з API.');
    $code=(int)wp_remote_retrieve_response_code($r);
    $json=json_decode(wp_remote_retrieve_body($r),true);
    if ($code<200 || $code>=300 || !empty($json['error'])) {
        $sub=absint($json['error']['code']??0);
        $subcode=absint($json['error']['error_subcode']??0);
        $msg='API HTTP '.$code.($sub?' / code '.$sub:'').($subcode?' / subcode '.$subcode:'').'. ';
        $msg.=$sub===190?'Недійсний або прострочений токен Meta. Підключіть сторінку заново.':'Перевірте токен, дозволи та параметри.';
        if ($publishes && ($code>=500 || $code===408 || ($code>=200&&$code<300))) return new WP_Error('uncertain',$msg.' Перевірте соцмережу перед повтором.');
        if ($sub===190) return new WP_Error('expired',$msg);
        if ($code===429 || ($code===400 && (in_array($sub,[4,17,32,613],true) || !empty($json['error']['is_transient'])))) {
            return new WP_Error('temporary','Тимчасова відмова API або ліміт запитів. HTTP '.$code.' / code '.$sub);
        }
        return new WP_Error('api',$msg);
    }
    return ['data'=>is_array($json)?$json:[],'response'=>$r];
}
function ocsp_graph(array $s,string $path,string $token,string $method='GET',?array $body=null,bool $publishes=false) {
    if (!preg_match('/^v\d{1,2}\.\d{1,2}$/D',$s['meta_version'])) return new WP_Error('version','Некоректна версія Meta API.');
    return ocsp_request('https://graph.facebook.com/'.$s['meta_version'].'/'.$path,$token,$method,$body,[],$publishes);
}
function ocsp_image(int $id) {
    if (!$id || !wp_attachment_is_image($id)) return new WP_Error('image','Потрібне зображення з медіатеки.');
    $file=get_attached_file($id); $upload=wp_upload_dir();
    if (!$file || !is_readable($file) || !empty($upload['error'])) return new WP_Error('image','Локальне зображення недоступне.');
    $dir=trailingslashit($upload['basedir']).'ocsp-media';
    if (!wp_mkdir_p($dir)) return new WP_Error('image','Не вдалося створити папку зображень.');
    $name=$id.'-'.substr(hash('sha256',$file.'|'.filemtime($file).'|'.filesize($file)),0,16).'.jpg';
    $out=$dir.'/'.$name;
    if (!is_file($out)) {
        $editor=wp_get_image_editor($file);
        if (is_wp_error($editor)) return new WP_Error('image','GD/Imagick не відкриває зображення.');
        $size=$editor->get_size(); $w=(int)($size['width']??0); $h=(int)($size['height']??0);
        $side=min(1080,$w,$h);
        if ($side<320) return new WP_Error('image','Зображення замале (мінімум 320 × 320).');
        $src=min($w,$h);
        if ($w/$h>=0.8 && $w/$h<=1.91) {
            $crop=$w>1080?$editor->resize(1080,1350,false):true;
        } else {
        $crop=$editor->crop((int)(($w-$src)/2),(int)(($h-$src)/2),$src,$src,$side,$side);
        }
        if (is_wp_error($crop)) return new WP_Error('image','Не вдалося обрізати зображення.');
        $editor->set_quality(85); $saved=$editor->save($out,'image/jpeg');
        if (is_wp_error($saved)) return new WP_Error('image','Не вдалося зберегти JPEG.');
    }
    $url=trailingslashit($upload['baseurl']).'ocsp-media/'.$name;
    if (!wp_http_validate_url($url) || wp_parse_url($url,PHP_URL_SCHEME)!=='https') return new WP_Error('image','Потрібен публічний HTTPS URL зображення.');
    if (filesize($out)>8000000) return new WP_Error('image','JPEG перевищує 8 МБ.');
    return ['url'=>$url,'file'=>$out];
}
function ocsp_publish(string $n,array $p,array $s) {
    $token=ocsp_token($n,$s); $id=$s[$n.'_id']; $caption=ocsp_caption($p,$n);
    if ($n==='fb') {
        $identity=ocsp_meta_page_identity($s,$token,$id);
        if(is_wp_error($identity)) return $identity;
        if ($p['image']) { $img=ocsp_image($p['image']); if(is_wp_error($img)) return $img;
            $r=ocsp_graph($s,$id.'/photos',$token,'POST',['url'=>$img['url'],'caption'=>$caption,'published'=>'true'],true);
        } else $r=ocsp_graph($s,$id.'/feed',$token,'POST',['message'=>$caption,'link'=>$p['url']],true);
        if (is_wp_error($r)) return $r;
        return $r['data']['post_id']??$r['data']['id']??new WP_Error('uncertain','Facebook не повернув ID поста. Перевірте сторінку.');
    }
    if ($n==='ig') {
        $check=ocsp_ig_identity($s,$token,$id);
        if (is_wp_error($check)) return $check;
        $img=ocsp_image($p['image']); if(is_wp_error($img)) return $img;
        $r=ocsp_graph($s,$id.'/media',$token,'POST',['image_url'=>$img['url'],'caption'=>$caption]);
        if (is_wp_error($r)) return $r;
        $container=(string)($r['data']['id']??''); if(!ctype_digit($container)) return new WP_Error('container','Instagram не повернув ID контейнера.');
        $status='';
        for($i=0;$i<3;$i++) {
            $check=ocsp_graph($s,$container.'?fields=status_code',$token);
            if(is_wp_error($check)) return $check;
            $status=$check['data']['status_code']??'';
            if ($status==='FINISHED') break;
            if ($status!=='IN_PROGRESS') return new WP_Error('container','Instagram не підготував медіа.');
            if ($i<2) sleep(2);
        }
        if ($status!=='FINISHED') return new WP_Error('temporary','Медіа ще обробляється. Можна повторити завдання пізніше.');
        $r=ocsp_graph($s,$id.'/media_publish',$token,'POST',['creation_id'=>$container],true);
        if(is_wp_error($r)) return $r;
        return $r['data']['id']??new WP_Error('uncertain','Instagram не повернув ID поста. Перевірте акаунт.');
    }
    if ($n!=='li'||!preg_match('/^urn:li:(person|organization):[A-Za-z0-9_-]+$/D',$id)||!preg_match('/^\d{6}$/D',$s['linkedin_version'])) return new WP_Error('id','Некоректний LinkedIn URN або версія API.');
    $headers=['LinkedIn-Version'=>$s['linkedin_version'],'X-Restli-Protocol-Version'=>'2.0.0','Content-Type'=>'application/json'];
    $article=['source'=>$p['url'],'title'=>ocsp_cut($p['title'],200),'description'=>ocsp_cut($p['description'],256)];
    if ($p['image']) {
        $img=ocsp_image($p['image']); if(is_wp_error($img)) return $img;
        $init=ocsp_request('https://api.linkedin.com/rest/images?action=initializeUpload',$token,'POST',wp_json_encode(['initializeUploadRequest'=>['owner'=>$id]]),$headers);
        if(is_wp_error($init)) return $init;
        $upload=$init['data']['value']['uploadUrl']??''; $urn=$init['data']['value']['image']??'';
        $host=wp_parse_url($upload,PHP_URL_HOST);
        if(!is_string($host)||!preg_match('/(^|\.)linkedin\.com$/D',$host)||wp_parse_url($upload,PHP_URL_SCHEME)!=='https'||!preg_match('/^urn:li:image:[A-Za-z0-9_-]+$/D',$urn)) return new WP_Error('image','LinkedIn не повернув коректну адресу завантаження.');
        $bytes=file_get_contents($img['file']); if($bytes===false) return new WP_Error('image','Не вдалося прочитати JPEG.');
        $put=ocsp_request($upload,$token,'PUT',$bytes,['Content-Type'=>'application/octet-stream']); if(is_wp_error($put)) return $put;
        $article['thumbnail']=$urn;
    }
    $post=['author'=>$id,'commentary'=>$caption,'visibility'=>'PUBLIC','distribution'=>['feedDistribution'=>'MAIN_FEED','targetEntities'=>[],'thirdPartyDistributionChannels'=>[]],'content'=>['article'=>$article],'lifecycleState'=>'PUBLISHED','isReshareDisabledByAuthor'=>false];
    $r=ocsp_request('https://api.linkedin.com/rest/posts',$token,'POST',wp_json_encode($post,JSON_UNESCAPED_UNICODE),$headers,true);
    if(is_wp_error($r)) return $r;
    $remote=wp_remote_retrieve_header($r['response'],'x-restli-id');
    return $remote?:new WP_Error('uncertain','LinkedIn не повернув ID поста. Перевірте профіль.');
}
function ocsp_check(string $n,array $s) {
    if(!ocsp_ready($n,$s)) return new WP_Error('connection','Заповніть ID, токен та увімкніть мережу.');
    $id=$s[$n.'_id']; $token=ocsp_token($n,$s);
    if($n==='li') {
        if(!preg_match('/^urn:li:(person|organization):[A-Za-z0-9_-]+$/D',$id)) return new WP_Error('id','Некоректний URN.');
        return new WP_Error('check','LinkedIn: дозвіл запису перевіряється реальною ручною публікацією.');
    }
    if($n==='fb') {
        $r=ocsp_meta_page_identity($s,$token,$id);
        return is_wp_error($r)?$r:'Facebook-сторінку підтверджено: '.($r['name']??$id).'. Дозвіл публікації потребує ручного тесту.';
    }
    if(!ctype_digit($id)) return new WP_Error('id','Некоректний ID.');
    $r=ocsp_ig_identity($s,$token,$id);
    return is_wp_error($r)?$r:'Підтверджено @orbicode_org.';
}
function ocsp_ig_identity(array $s,string $token,string $id) {
    if (!ctype_digit($id)) return new WP_Error('id','Некоректний Instagram ID.');
    $page=ocsp_meta_page_identity($s,$token,$s['fb_id']);
    if (is_wp_error($page)) return $page;
    $r=ocsp_graph($s,'me?fields=instagram_business_account{id,username}',$token);
    if (is_wp_error($r)) return $r;
    $ig=$r['data']['instagram_business_account']??[];
    if ((string)($ig['id']??'')!==$id || ($ig['username']??'')!=='orbicode_org') return new WP_Error('instagram','Не підтверджено зв’язок з @orbicode_org.');
    return $ig;
}
