<?php
if (!defined('ABSPATH')) exit;
function ocsp_table(): string { global $wpdb; return $wpdb->prefix . 'ocsp_jobs'; }
function ocsp_defaults(): array {
    return ['active'=>0,'blog'=>1,'service'=>1,'meta_version'=>'v27.0','linkedin_version'=>'202609','fb_on'=>0,'ig_on'=>0,'li_on'=>0,'fb_id'=>'','ig_id'=>'','li_id'=>'','fb_token'=>'','ig_token'=>'','li_token'=>'','fallback'=>0];
}
// The option and its rollback copy never contain new plaintext credentials.
function ocsp_seal(string $value): string {
    if ($value==='') return '';
    $iv=random_bytes(12);
    $cipher=openssl_encrypt($value,'aes-256-gcm',hash('sha256',wp_salt('auth').'|ocsp',true),OPENSSL_RAW_DATA,$iv,$tag);
    if ($cipher===false) throw new RuntimeException('Не вдалося захистити облікові дані.');
    return 'enc1:'.base64_encode($iv.$tag.$cipher);
}
function ocsp_open(string $value): string {
    if (!str_starts_with($value,'enc1:')) return $value;
    $raw=base64_decode(substr($value,5),true);
    if ($raw===false || strlen($raw)<29 || !function_exists('openssl_decrypt')) return '';
    return (string)openssl_decrypt(substr($raw,28),'aes-256-gcm',hash('sha256',wp_salt('auth').'|ocsp',true),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
}
function ocsp_protect(array $s): array {
    foreach (array_keys(ocsp_networks()) as $n) {
        $key=$n.'_token';
        if (!empty($s[$key]) && !str_starts_with($s[$key],'enc1:')) $s[$key]=ocsp_seal($s[$key]);
    }
    return $s;
}
function ocsp_migrate(): void {
    if (get_option('ocsp_backup_012') || !function_exists('openssl_encrypt')) return;
    ocsp_lock(function(){
        $s=ocsp_protect(ocsp_settings());
        if (add_option('ocsp_backup_012',['settings'=>$s,'services'=>ocsp_services(),'time'=>time()],'','no')) {
            update_option('ocsp_settings',$s,false);
        }
    });
}
function ocsp_save(array $s): void {
    if (!function_exists('openssl_encrypt') || !get_option('ocsp_backup_012')) wp_die('Перевірте OpenSSL і резервну копію налаштувань.');
    update_option('ocsp_settings',ocsp_protect($s),false);
    if (!empty($s['active'])) ocsp_kick();
}
function ocsp_settings(): array { return wp_parse_args((array)get_option('ocsp_settings', []), ocsp_defaults()); }
function ocsp_services(): array { return (array)get_option('ocsp_services', []); }
function ocsp_token(string $network, array $s): string {
    $constant = 'OCSP_' . strtoupper($network) . '_TOKEN';
    return defined($constant) ? (string)constant($constant) : ocsp_open((string)$s[$network.'_token']);
}
function ocsp_networks(): array { return ['fb'=>'Facebook','ig'=>'Instagram','li'=>'LinkedIn']; }
function ocsp_lang(string $network): string { return $network === 'li' ? 'en' : 'uk'; }
function ocsp_ready(string $n, array $s): bool { return ($n!=='li' || ($s['li_expiry']??PHP_INT_MAX)>time()) && !empty($s[$n.'_on']) && get_option('ocsp_invalid_'.$n)!==ocsp_target($n,$s) && !empty($s[$n.'_id']) && ocsp_token($n,$s) !== ''; }
function ocsp_target(string $n, array $s): string { return hash('sha256', $n.'|'.$s[$n.'_id']); }
function ocsp_schedules(array $s): array {
    $s['ocsp_minute']=['interval'=>60,'display'=>'OrbiCode: 1 хвилина'];
    return $s;
}
function ocsp_install(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $t=ocsp_table(); $charset=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $t (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        job_key char(64) NOT NULL,
        kind varchar(10) NOT NULL,
        source_id bigint(20) unsigned NOT NULL,
        network varchar(4) NOT NULL,
        target char(64) NOT NULL,
        cycle varchar(64) NOT NULL DEFAULT '',
        status varchar(16) NOT NULL,
        remote_id varchar(255) NOT NULL DEFAULT '',
        detail varchar(255) NOT NULL DEFAULT '',
        updated datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY job_key (job_key),
        KEY source_target (kind,network,target,source_id),
        KEY updated (updated)
    ) $charset;");
    add_option('ocsp_settings',ocsp_defaults(),'','no');
    add_option('ocsp_services',[],'','no');
    ocsp_boot_schedule();
}
function ocsp_deactivate(): void {
    foreach (['ocsp_dispatch_tick','ocsp_dispatch_now','ocsp_blog_tick','ocsp_service_tick','ocsp_retry_tick'] as $hook) wp_unschedule_hook($hook);
}
function ocsp_boot_schedule(): void {
    if (get_option('ocsp_schedule_version')!==OCSP_VERSION) {
        foreach (['ocsp_blog_tick','ocsp_service_tick','ocsp_retry_tick'] as $hook) wp_unschedule_hook($hook);
        update_option('ocsp_schedule_version',OCSP_VERSION,false);
    }

    if (!wp_next_scheduled('ocsp_dispatch_tick')) wp_schedule_event(time(),'ocsp_minute','ocsp_dispatch_tick');
}
function ocsp_kick(): void {
    if (!wp_next_scheduled('ocsp_dispatch_now')) wp_schedule_single_event(time(),'ocsp_dispatch_now');
}
function ocsp_interval(string $kind): int { return $kind==='blog'?5*HOUR_IN_SECONDS:2*DAY_IN_SECONDS; }
function ocsp_due_key(string $n,array $s): string { return 'ocsp_due_blog_'.ocsp_target($n,$s); }
function ocsp_next_due(string $kind,int $previous,int $now): int { return $previous>0?$previous:($kind==='blog'?$now:$now+ocsp_interval('service')); }
function ocsp_dispatch(): void {
    // Keep the actual publication off the admin request. Each target has its own persisted deadline.
    ocsp_lock(function() {
        update_option('ocsp_heartbeat',time(),false);
        $s=ocsp_settings();
        if (empty($s['active']) || !function_exists('pll_get_post_language')) return;
        $s=ocsp_li_renew($s);
        $nets=array_filter(array_keys(ocsp_networks()),static fn($n)=>ocsp_ready($n,$s));
        if (!$nets) return;
        $now=time();
        ocsp_retries($s);
        if (!empty($s['service']) && !(int)get_option('ocsp_due_service',0)) update_option('ocsp_due_service',ocsp_next_due('service',0,$now),false);
        if (!empty($s['blog'])) foreach($nets as $n) {
            $key=ocsp_due_key($n,$s); $due=ocsp_next_due('blog',(int)get_option($key,0),$now);
            if ($due>time()) continue;
            $source=ocsp_next_blog($n,$s);
            if (!$source) continue;
            // Advance before making a remote request, preventing bursts after a timeout or missed Cron.
            update_option($key,time()+ocsp_interval('blog'),false);
            ocsp_run_locked('blog',false,$source,$n);
        }
        if (!empty($s['service']) && (int)get_option('ocsp_due_service',0)<=time() && array_filter(ocsp_services(),static fn($v)=>!empty($v['enabled']))) {
            update_option('ocsp_due_service',time()+ocsp_interval('service'),false);
            ocsp_run_locked('service');
        }
    });
}

function ocsp_lock(callable $fn) {
    global $wpdb;
    $name='ocsp_'.substr(hash('sha256',DB_NAME.'|'.$wpdb->prefix),0,48);
    if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name))!=='1') return new WP_Error('busy','Інше завдання вже виконується або блокування недоступне.');
    try { return $fn(); } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name)); }
}
function ocsp_is_language(int $id,string $lang): bool {
    return function_exists('pll_get_post_language') && pll_get_post_language($id,'slug') === $lang;
}
function ocsp_text(string $s): string { return trim(wp_strip_all_tags(html_entity_decode($s,ENT_QUOTES|ENT_HTML5,'UTF-8'),true)); }
function ocsp_cut(string $s,int $n): string {
    if (function_exists('mb_substr')) return mb_substr($s,0,$n,'UTF-8');
    preg_match_all('/./us',$s,$m); return implode('',array_slice($m[0]??[],0,$n));
}
function ocsp_hashtags(array $names): string {
    $tags=[];
    foreach ($names as $name) {
        $v=preg_replace('/[^\p{L}\p{M}\p{N}_]+/u','',ocsp_text((string)$name));
        if ($v!==null && $v!=='') { $tag='#'.ocsp_cut($v,80); $key=function_exists('mb_strtolower')?mb_strtolower($tag,'UTF-8'):strtolower($tag); $tags[$key]=$tag; }
    }
    return implode(' ',array_slice(array_values($tags),0,15));
}
function ocsp_manual_tags(string $s): string {
    if (str_contains($s,'#')) { preg_match_all('/#([\p{L}\p{M}\p{N}_]+)/u',$s,$m); return ocsp_hashtags($m[1]??[]); }
    return ocsp_hashtags(preg_split('/[,;\r\n]+/u',$s)?:[]);
}
function ocsp_caption(array $p,string $n): string {
    $tail=($n==='ig' ? "\n\nАдреса для копіювання: " : "\n\n").$p['url'];
    $tags=$n==='ig'?implode(' ',array_slice(preg_split('/\s+/u',$p['tags'])?:[],0,5)):$p['tags'];
    $tail.=$tags!=='' ? "\n\n".$tags : '';
    $limit=$n==='ig'?2200:($n==='li'?3000:5000);
    preg_match_all('/./us',$tail,$m); $budget=max(0,$limit-count($m[0]??[]));
    return ocsp_cut($p['title']."\n\n".$p['description'],$budget).$tail;
}
function ocsp_uk_copy(string $title,string $text): bool {
    foreach ([$title,$text] as $value) {
        if (!preg_match('/[а-яіїєґ]/iu',$value) || preg_match('/[ёыэъ]/iu',$value)) return false;
    }
    return true;
}
function ocsp_en_copy(string $title,string $description,string $tags,string $url): bool {
    return preg_match('/[A-Za-z]/',$title) && preg_match('/[A-Za-z]/',$description)
        && !preg_match('/\p{Cyrillic}/u',$title.$description.$tags)
        && str_starts_with($url,'https://orbicode.org/en/');
}

function ocsp_import_english(): int {
    $services=ocsp_services();
    $count=0;
    if (!function_exists('pll_get_post')) return 0;
    foreach ($services as $source=>&$service) {
        $id=(int)pll_get_post($source,'en');
        if (!$id || get_post_status($id)!=='publish' || !ocsp_is_language($id,'en') || !current_user_can('edit_post',$source)) continue;
        $title=ocsp_text(get_the_title($id));
        $copy=ocsp_text(get_post_field('post_excerpt',$id));
        if (!ocsp_en_copy($title,$copy,'',get_permalink($id))) continue;
        if (empty($service['en_description'])) $service['en_description']=$copy;
        if (empty($service['en_tags'])) $service['en_tags']=ocsp_hashtags([$title,'OrbiCode']);
        $count++;
    }
    unset($service);
    update_option('ocsp_services',$services,false);
    return $count;
}
function ocsp_payload(string $kind,int $source,string $n,array $s) {
    $id=$source; $service=[]; $lang=ocsp_lang($n);
    if ($kind==='service') {
        $service=ocsp_services()[$source]??[];
        if (empty($service['enabled'])) return new WP_Error('service','Послугу вимкнено.');
        if ($lang==='en') $id=function_exists('pll_get_post')?(int)pll_get_post($source,'en'):0;
    }
    if (!$id) return new WP_Error('source','Матеріал відсутній.');
    $p=get_post($id);
    if (!$p || $p->post_status!=='publish' || $p->post_password!=='' || !ocsp_is_language($id,$lang) || ($kind==='blog' && $p->post_type!=='post')) return new WP_Error('source','Немає відкритого опублікованого матеріалу потрібною мовою.');
    if ($kind==='blog') {
        if (get_post_meta($id,'_ocsp_excluded',true)) return new WP_Error('excluded','Запис виключено.');
        $description=ocsp_text($p->post_excerpt ?: strip_shortcodes($p->post_content));
        $description=ocsp_cut($description,450);
        $tags=wp_get_post_tags($id,['fields'=>'names']);
        $tags=is_wp_error($tags)?'':ocsp_hashtags($tags);
        $image=(int)get_post_thumbnail_id($id);
    } else {
        $description=trim((string)($service[$lang.'_description']??''));
        if ($description==='') return new WP_Error($lang==='en'?'source':'description','Не задано опис послуги потрібною мовою.');
        $tags=ocsp_manual_tags((string)($service[$lang.'_tags']??''));
        $image=(int)($service['image']??0);
    }
    $url=add_query_arg(['utm_source'=>['fb'=>'facebook','ig'=>'instagram','li'=>'linkedin'][$n],'utm_medium'=>'social','utm_campaign'=>$kind==='blog'?'blog':'services'],get_permalink($id));
    if ($n==='ig') $url=get_permalink($id);
    if ($n==='li' && !ocsp_en_copy(ocsp_text(get_the_title($id)),$description,$tags,$url)) return new WP_Error('source','Перевірте англомовну версію матеріалу.');
    if ($n!=='li' && !$image && empty($s['fallback'])) return new WP_Error('image','Додайте головне або резервне зображення.');
    if ($n!=='li' && !ocsp_uk_copy(ocsp_text(get_the_title($id)),$description)) return new WP_Error('language','Перевірте українську версію матеріалу.');
    return ['title'=>ocsp_text(get_the_title($id)),'description'=>$description,'tags'=>$tags,'url'=>$url,'image'=>$image ?: (int)$s['fallback']];
}
function ocsp_job_key(string $kind,int $source,string $n,string $target,string $cycle): string { return hash('sha256',implode('|',[$kind,$source,$n,$target,$cycle])); }
function ocsp_job_update(int $id,string $status,string $detail='',string $remote=''): bool {
    global $wpdb;
    return $wpdb->update(ocsp_table(),['status'=>$status,'detail'=>ocsp_cut($detail,250),'remote_id'=>ocsp_cut($remote,250),'updated'=>gmdate('Y-m-d H:i:s')],['id'=>$id])!==false;
}
function ocsp_retry_delay(int $count): int { return [900,3600][$count]??0; }
function ocsp_retries(array $s): void {
    global $wpdb;
    $pending=get_option('ocsp_retries',[]);
    foreach ($pending as $id=>$item) {
        if ($item['due']>time()) continue;
        $job=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d',ocsp_table(),$id));
        if (!$job || $job->status!=='failed' || $job->target!==ocsp_target($job->network,$s)) {
            unset($pending[$id]);
            update_option('ocsp_retries',$pending,false);
            continue;
        }
        if (empty($s[$job->kind]) || !ocsp_ready($job->network,$s)) continue;
        ocsp_attempt($job->kind,(int)$job->source_id,$job->network,$s,$job->cycle,(int)$id);
        break;
    }
}
function ocsp_attempt(string $kind,int $source,string $n,array $s,string $cycle='',int $retry=0) {
    global $wpdb;
    if (!ocsp_ready($n,$s)) return new WP_Error('connection','Мережу не налаштовано або вимкнено.');
    $target=ocsp_target($n,$s); $key=ocsp_job_key($kind,$source,$n,$target,$cycle); $table=ocsp_table();
    $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE job_key=%s",$table,$key));
    if ($existing && (!$retry || (int)$existing->id!==$retry || $existing->status!=='failed')) return new WP_Error('duplicate','Завдання вже існує. Перевірте журнал.');
    $payload=ocsp_payload($kind,$source,$n,$s);
    if (is_wp_error($payload) && $kind==='service' && $payload->get_error_code()==='source') return $payload; // Missing translation: skip.
    if (!$existing) {
        if (!$wpdb->insert($table,['job_key'=>$key,'kind'=>$kind,'source_id'=>$source,'network'=>$n,'target'=>$target,'cycle'=>$cycle,'status'=>'sending','updated'=>gmdate('Y-m-d H:i:s')])) return new WP_Error('db','Не вдалося зарезервувати завдання.');
        $job=(int)$wpdb->insert_id;
    } else { $job=(int)$existing->id; if (!ocsp_job_update($job,'sending')) return new WP_Error('db','Не вдалося оновити завдання.'); }
    $pending=get_option('ocsp_retries',[]);
    $count=$pending[$job]['count']??0;
    if (isset($pending[$job])) {
        unset($pending[$job]);
        update_option('ocsp_retries',$pending,false);
    }
    if (is_wp_error($payload)) { ocsp_job_update($job,'failed',$payload->get_error_message()); return $payload; }
    try { $result=ocsp_publish($n,$payload,$s); }
    catch (Throwable $e) { $result=new WP_Error('uncertain','Перервано виконання; перевірте соцмережу перед повтором.'); }
    if (is_wp_error($result)) {
        if ($result->get_error_code()==='temporary' && ($delay=ocsp_retry_delay($count))) {
            $pending[$job]=['count'=>$count+1,'due'=>time()+$delay];
            update_option('ocsp_retries',$pending,false);
        }
        if ($result->get_error_code()==='expired') update_option('ocsp_invalid_'.$n,ocsp_target($n,$s),false);
        ocsp_job_update($job,$result->get_error_code()==='uncertain'?'uncertain':'failed',$result->get_error_message()); return $result; }
    if (!ocsp_job_update($job,'published','Успішно',(string)$result)) return new WP_Error('uncertain','Пост створено, але статус не збережено. Перевірте журнал.');
    return $result;
}
function ocsp_blog_query(string $n,array $s): array {
    global $wpdb; $t=ocsp_table();
    $excluded=$wpdb->get_col($wpdb->prepare("SELECT source_id FROM %i WHERE kind='blog' AND network=%s AND target=%s",$t,$n,ocsp_target($n,$s)));
    return ['post_type'=>'post','post_status'=>'publish','has_password'=>false,'lang'=>ocsp_lang($n),'suppress_filters'=>false,'fields'=>'ids','numberposts'=>1,'orderby'=>['date'=>'ASC','ID'=>'ASC'],'post__not_in'=>array_map('intval',$excluded),'meta_query'=>[['key'=>'_ocsp_excluded','compare'=>'NOT EXISTS']]];
}
function ocsp_next_blog(string $n,array $s): int {
    $args=ocsp_blog_query($n,$s);
    if ($n==='li') {
        $args['numberposts']=25;
        for ($args['offset']=0;;$args['offset']+=25) {
            $batch=get_posts($args);
            foreach ($batch as $id) if (!is_wp_error(ocsp_payload('blog',$id,$n,$s))) return (int)$id;
            if (count($batch)<25) return 0;
        }
    }
    $ids=get_posts($args);
    return (int)($ids[0]??0);
}
function ocsp_run(string $kind,bool $manual=false,int $source=0,string $network='') {
    return ocsp_lock(static fn()=>ocsp_run_locked($kind,$manual,$source,$network));
}
function ocsp_run_locked(string $kind,bool $manual=false,int $source=0,string $network='') {
        $s=ocsp_settings();
        if (!$manual && (empty($s['active']) || empty($s[$kind]))) return [];
        if (!function_exists('pll_get_post_language')) return new WP_Error('polylang','Polylang не активний. Публікації призупинено.');
        $nets=array_filter(array_keys(ocsp_networks()),static fn($n)=>ocsp_ready($n,$s)&&(!$network||$network===$n));
        if (!$nets) return new WP_Error('connection','Немає підключених мереж.');
        $out=[];
        if ($kind==='blog') {
            foreach($nets as $n) { $id=$source?:ocsp_next_blog($n,$s); if($id && ocsp_is_language($id,ocsp_lang($n))) $out[$n]=ocsp_attempt('blog',$id,$n,$s); }
        } else {
            $services=array_keys(array_filter(ocsp_services(),static fn($v)=>!empty($v['enabled'])));
            if (!$services) return [];
            if (!$source) {
                $last=(int)get_option('ocsp_service_cursor',0); $index=array_search($last,$services,true);
                $source=(int)$services[$index===false?0:($index+1)%count($services)];
                update_option('ocsp_service_cursor',$source,false);
            }
            $cycle=$manual?'manual-'.(string)floor(time()/300):wp_generate_uuid4();
            foreach($nets as $n) $out[$n]=ocsp_attempt('service',$source,$n,$s,$cycle);
        }
        return $out;
}
function ocsp_update($update,array $data,string $file) {
    if ($file!==plugin_basename(OCSP_FILE)) return $update;
    $release=get_transient('ocsp_github_release');
    if ($release===false) {
        $r=wp_safe_remote_get('https://api.github.com/repos/wwwbiidsite-source/orbicode-social-publisher/releases/latest',['timeout'=>8,'headers'=>['Accept'=>'application/vnd.github+json']]);
        $release=(!is_wp_error($r)&&wp_remote_retrieve_response_code($r)===200)?json_decode(wp_remote_retrieve_body($r),true):[];
        set_transient('ocsp_github_release',$release?:[],$release?6*HOUR_IN_SECONDS:300);
    }
    $version=ltrim((string)($release['tag_name']??''),'v');
    if (!preg_match('/^\d+\.\d+\.\d+$/D',$version) || !version_compare($version,OCSP_VERSION,'>') || !empty($release['prerelease'])) return $update;
    foreach(($release['assets']??[]) as $a) {
        $url=$a['browser_download_url']??'';
        if (($a['name']??'')==='orbicode-social-publisher.zip' && $url==='https://github.com/wwwbiidsite-source/orbicode-social-publisher/releases/download/v'.$version.'/orbicode-social-publisher.zip') return ['id'=>$data['UpdateURI'],'slug'=>'orbicode-social-publisher','version'=>$version,'package'=>$url,'url'=>'https://github.com/wwwbiidsite-source/orbicode-social-publisher/releases','tested'=>'','requires_php'=>'8.1'];
    }
    return $update;
}

