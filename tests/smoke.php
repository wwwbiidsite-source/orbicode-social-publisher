<?php
// Standalone logic and HTTP-contract tests. No requests are sent to real APIs.
define('ABSPATH',__DIR__); define('HOUR_IN_SECONDS',3600); define('DAY_IN_SECONDS',86400);
class WP_Error { public function __construct(private string $code,private string $message){} public function get_error_code(){return $this->code;} public function get_error_message(){return $this->message;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_strip_all_tags($s,$remove_breaks=false){return strip_tags($s);}
function absint($n){return abs((int)$n);}
function wp_json_encode($a,$flags=0){return json_encode($a,$flags);}
function wp_safe_remote_request($url,$args){$GLOBALS['requests'][]=[$url,$args];return array_shift($GLOBALS['responses']);}
function wp_remote_retrieve_response_code($r){return $r['code'];}
function wp_remote_retrieve_body($r){return $r['body']??'';}
function wp_remote_retrieve_header($r,$key){return $r['headers'][$key]??'';}
require __DIR__.'/../includes/core.php'; require __DIR__.'/../includes/api.php'; require __DIR__.'/../includes/meta-connect.php';
require __DIR__.'/../includes/linkedin.php';
$checks=0;
function verify($test,$message){global $checks; if(!$test){fwrite(STDERR,"FAIL: $message\n");exit(1);} $checks++;echo "PASS: $message\n";}
verify(ocsp_lang('fb')==='uk'&&ocsp_lang('ig')==='uk'&&ocsp_lang('li')==='en','Network language rules');
verify(ocsp_interval('blog')===18000,'Blog 5 hours');
verify(ocsp_interval('service')===172800,'Services 48 hours');
verify(ocsp_defaults()['active']===0,'Automation disabled on install');
verify(ocsp_hashtags(['WordPress','SEO','Розробка сайтів','SEO'])==='#WordPress #SEO #Розробкасайтів','Unicode hashtag normalization and deduplication');
verify(ocsp_manual_tags('#WordPress #SEO')==='#WordPress #SEO','Manual hashtags');
$p=['title'=>'Test','description'=>str_repeat('а',3000),'tags'=>'#a #b #c #d #e #f','url'=>'https://example.org/post','image'=>0];
verify(str_ends_with(ocsp_caption($p,'ig'),'#a #b #c #d #e'),'Instagram caps hashtags at five');
verify(str_contains(ocsp_caption($p,'ig'),$p['url']),'Instagram includes article URL');
verify(str_contains(ocsp_caption($p,'li'),$p['url']),'LinkedIn contains URL');
verify(ocsp_job_key('blog',1,'fb','a','')!==ocsp_job_key('blog',1,'ig','a',''),'Network deduplication keys');
verify(ocsp_job_key('service',1,'fb','a','x')!==ocsp_job_key('service',1,'fb','a','y'),'Recurring service cycles');
$s=ocsp_defaults();$s['fb_id']='111312870699462';$s['fb_token']='test';$s['li_id']='urn:li:person:abc';$s['li_token']='test';
$GLOBALS['requests']=[];$GLOBALS['responses']=[['code'=>200,'body'=>'{"id":"111312870699462","name":"Company","category":"Business","username":"orbicodeorg"}'],['code'=>200,'body'=>'{"id":"123_456"}']];
verify(ocsp_publish('fb',$p,$s)==='123_456','Facebook feed response');
verify(str_ends_with($GLOBALS['requests'][1][0],'/111312870699462/feed'),'Facebook feed endpoint');
$GLOBALS['responses']=[['code'=>200,'body'=>'{"sub":"abc"}'],['code'=>201,'headers'=>['x-restli-id'=>'urn:li:share:123']]];
verify(ocsp_publish('li',$p,$s)==='urn:li:share:123','LinkedIn article post response');
verify($GLOBALS['requests'][2][0]==='https://api.linkedin.com/v2/userinfo','Member identity checked before posting');
$body=json_decode($GLOBALS['requests'][3][1]['body'],true);
verify($body['content']['article']['source']===$p['url']&&$body['author']===$s['li_id'],'LinkedIn article author and URL');
$GLOBALS['responses']=[['code'=>200,'body'=>'{"sub":"another"}']];
verify(ocsp_publish('li',$p,$s)->get_error_code()==='li_identity' && count($GLOBALS['requests'])===5,'Mismatched member blocks publication');
$GLOBALS['responses']=[['code'=>200,'body'=>'{}']];
verify(is_wp_error(ocsp_li_member('test')),'No member ID fails closed');
verify(ocsp_li_scope(true)==='openid profile w_member_social' && !str_contains(ocsp_li_scope(false),'w_member_social'),'Separate member and organization grants');
$GLOBALS['responses']=[new WP_Error('timeout','private details')];
$r=ocsp_request('https://example.org','test','POST',[],[],true);
verify($r->get_error_code()==='uncertain'&&!str_contains($r->get_error_message(),'private details'),'Ambiguous publish does not expose transport details');
$GLOBALS['responses']=[['code'=>429,'body'=>'{"error":{"code":4}}']];
verify(ocsp_request('https://example.org','test','POST',[],[],true)->get_error_code()==='temporary','Definite rate limit is retryable');
$GLOBALS['responses']=[['code'=>503]];
verify(ocsp_request('https://example.org','test','POST',[],[],true)->get_error_code()==='uncertain','Server failure treated as uncertain');
verify(ocsp_next_due('blog',0,1000)===1000,'New blog connection due immediately');
verify(ocsp_next_due('service',0,1000)===173800,'First service due after 48 hours');
verify(ocsp_next_due('blog',19000,2000)===19000,'Saving again does not reset blog deadline');
verify(ocsp_next_due('service',173800,2000)===173800,'Service deadline persists');
$s['fb_id']='111'; $key=ocsp_due_key('fb',$s); $s['fb_id']='222';
verify($key!==ocsp_due_key('fb',$s),'New account has independent deadline');
verify(ocsp_schedules([])['ocsp_minute']['interval']===60,'Minute scheduler heartbeat');
verify(ocsp_meta_scopes(false)===['pages_show_list','pages_read_engagement','pages_manage_posts'],'Facebook OAuth only current Page scopes');
verify(in_array('instagram_content_publish',ocsp_meta_scopes(true),true)&&!in_array('manage_pages',ocsp_meta_scopes(true),true),'Instagram scopes and no obsolete permission');
verify(ocsp_meta_selector('https://www.facebook.com/orbicodeorg/')==='orbicodeorg'&&ocsp_meta_selector('https://evil.example/page')==='','Only exact Facebook page selector accepted');
verify(ocsp_meta_page_matches(['id'=>'111312870699462','username'=>'OrbiCodeOrg'],'orbicodeorg')&&!ocsp_meta_page_matches(['id'=>'124','username'=>'other'],'orbicodeorg'),'Exact page match');
$GLOBALS['responses']=[['code'=>200,'body'=>'{"id":"999","name":"Personal"}']];
verify(is_wp_error(ocsp_publish('fb',$p,$s)),'Personal or mismatched identity blocked before publish');
$GLOBALS['responses']=[['code'=>401,'body'=>'{"error":{"code":190,"error_subcode":463}}']];
$r=ocsp_request('https://example.org','test');
verify(str_contains($r->get_error_message(),'subcode 463')&&!str_contains($r->get_error_message(),'test'),'Meta error diagnostics without token');
$perms=[];foreach(ocsp_meta_scopes(true) as $permission) $perms[]=['permission'=>$permission,'status'=>'granted'];
$GLOBALS['responses']=[
 ['code'=>200,'body'=>json_encode(['data'=>$perms])],
 ['code'=>200,'body'=>'{"data":[{"id":"999","username":"other","access_token":"other-secret"}],"paging":{"next":"https://untrusted.example/","cursors":{"after":"cursor1"}}}'],
 ['code'=>200,'body'=>'{"data":[{"id":"111312870699462","username":"orbicodeorg","name":"OrbiCode","access_token":"page-secret"}]}'],
 ['code'=>200,'body'=>'{"id":"111312870699462","name":"OrbiCode","category":"Business","username":"orbicodeorg"}'],
 ['code'=>200,'body'=>'{"instagram_business_account":{"id":"456"}}'],
 ['code'=>200,'body'=>'{"id":"456","username":"orbicode_org"}']
];
$r=ocsp_meta_resolve($s,'user-secret','orbicodeorg',true);
verify(is_array($r)&&$r['fb_id']==='111312870699462'&&$r['fb_token']==='page-secret'&&$r['ig_id']==='456','User token resolves exact Page and linked Instagram');
verify(str_contains($GLOBALS['requests'][count($GLOBALS['requests'])-4][0],'after=cursor1'),'Pagination uses cursor on fixed Graph host');
$GLOBALS['responses']=[['code'=>200,'body'=>'{"data":[]}']];
verify(ocsp_meta_resolve($s,'user-secret','orbicodeorg',false)->get_error_code()==='permissions','Missing permissions prevent connection');
$GLOBALS['responses']=[['code'=>200,'body'=>'{"data":[]}'],['code'=>200,'body'=>'{}']];
verify(ocsp_meta_find_page($s,'user-secret','orbicodeorg')->get_error_code()==='page','No accessible target cannot silently connect another page');
function get_posts($args){$GLOBALS['query']=$args;return [75];}
$wpdb=new class {
    public $prefix='wp_';
    function prepare($sql,...$args){return $sql;}
    function get_col($query){return [76];}
};
ocsp_next_blog('ig',$s);
verify($query['orderby']===['date'=>'ASC','ID'=>'ASC'] && $query['lang']==='uk' && $query['post__not_in']===[76],'Oldest eligible Ukrainian article first');
$GLOBALS['responses']=[['code'=>200,'body'=>'{"id":"111312870699462","category":"Business","username":"different"}']];
verify(is_wp_error(ocsp_meta_page_identity($s,'example','111312870699462')),'Reject other business username');
verify(ocsp_retry_delay(0)===900 && ocsp_retry_delay(1)===3600 && ocsp_retry_delay(2)===0,'Bounded retries');
function wp_salt($scheme){return 'fixture';}
$sealed=ocsp_seal('fixture-value');
verify(!str_contains($sealed,'fixture-value') && ocsp_open($sealed)==='fixture-value','Secrets encrypted at rest');
verify(ocsp_open(substr($sealed,0,-6).'AAAAAA')==='','Reject tampering');
$catalog=require __DIR__.'/../includes/catalog.php';
verify(count($catalog)===17 && !isset($catalog[62]),'Service catalog excludes pricing page');
foreach ($catalog as [$slug,$media,$tags,$copy]) verify($media>0 && str_starts_with($slug,'service-') && substr_count($tags,'#')===3 && preg_match('/[іїє]/u',$copy),'Service '.$slug);
$s['fb_id']='111312870699462';
$GLOBALS['responses']=[['code'=>200,'body'=>'{"id":"111312870699462","username":"orbicodeorg","category":"Business"}'],['code'=>200,'body'=>'{"instagram_business_account":{"id":"456","username":"other"}}']];
verify(is_wp_error(ocsp_ig_identity($s,'fixture','456')),'Reject wrong Instagram');
$GLOBALS['responses']=[['code'=>200,'body'=>'{"data":[{"id":"111312870699462","access_token":"private"}]}']];
verify(!isset(ocsp_meta_find_page($s,'fixture','orbicodeorg',true)[0]['access_token']),'Page picker never includes credentials');
verify(!ocsp_uk_copy('English headline','Короткий опис') && !ocsp_uk_copy('Заголовок','English text') && ocsp_uk_copy('Як підготувати сайт','Читайте статтю'),'Both fields need Ukrainian copy');
define('OCSP_FILE','plugin.php');
define('OCSP_VERSION','0.2.0');
function plugin_basename($file){return $file;}
function get_transient($name){return $GLOBALS['release'];}
$release=['tag_name'=>'v0.2.1','assets'=>[['name'=>'orbicode-social-publisher.zip','browser_download_url'=>'https://github.com/wwwbiidsite-source/orbicode-social-publisher/releases/download/v0.2.1/orbicode-social-publisher.zip']]];
verify(ocsp_update(false,['UpdateURI'=>'repo'],OCSP_FILE)['version']==='0.2.1','Stable GitHub release offered');
$release['assets'][0]['browser_download_url']='https://example.org/package.zip';
verify(ocsp_update(false,['UpdateURI'=>'repo'],OCSP_FILE)===false,'Untrusted package rejected');
$responses=[['code'=>200,'body'=>'{"data":[]}'],['code'=>200,'body'=>'{"id":"111312870699462","username":"orbicodeorg","name":"OrbiCode","access_token":"fixture"}']];
$found=ocsp_meta_find_page($s,'fixture','111312870699462',true);
verify(is_array($found) && ($found[0]['id']??'')==='111312870699462' && !isset($found[0]['access_token']),'Empty accounts list falls back to verified Page endpoint');
$responses=[['code'=>200,'body'=>'{"data":[]}'],['code'=>200,'body'=>'{"id":"111312870699462","username":"other","access_token":"fixture"}']];
verify(is_wp_error(ocsp_meta_find_page($s,'fixture','111312870699462')),'Direct lookup fails closed on username mismatch');
verify(ocsp_en_copy('Web development','Build your website','#WordPress','https://orbicode.org/en/services/'),'English materials accepted');
verify(!ocsp_en_copy('Title','Опис','#SEO','https://orbicode.org/en/blog/'),'Mixed copy rejected');
verify(!ocsp_en_copy('Title','English','#SEO','https://orbicode.org/blog/'),'Wrong locale URL rejected');
verify(!ocsp_en_copy('Title','English','#Просування','https://orbicode.org/en/'),'Mixed tags rejected');
$permissions=['elements'=>[['elements'=>[['organization'=>'urn:li:organization:987','action'=>['OrganizationContentAuthorizationAction'=>['actionType'=>'ORGANIC_SHARE_CREATE']],'status'=>['com.linkedin.organization.Approved'=>[]]]]]]];
verify(ocsp_li_granted($permissions,'urn:li:organization:987') && !ocsp_li_granted($permissions,'urn:li:organization:999'),'Only explicitly approved organization');
verify(!ocsp_li_granted($permissions,'urn:li:person:987'),'No personal fallback');
verify(!ocsp_li_granted([],'urn:li:organization:987'),'Missing grant fails closed');
echo "$checks checks passed.\n";
