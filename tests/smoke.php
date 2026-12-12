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
require __DIR__.'/../includes/core.php'; require __DIR__.'/../includes/api.php';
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
verify(!str_contains(ocsp_caption($p,'ig'),$p['url']),'Instagram uses profile link');
verify(str_contains(ocsp_caption($p,'li'),$p['url']),'LinkedIn contains URL');
verify(ocsp_job_key('blog',1,'fb','a','')!==ocsp_job_key('blog',1,'ig','a',''),'Network deduplication keys');
verify(ocsp_job_key('service',1,'fb','a','x')!==ocsp_job_key('service',1,'fb','a','y'),'Recurring service cycles');
$s=ocsp_defaults();$s['fb_id']='123';$s['fb_token']='test';$s['li_id']='urn:li:person:abc';$s['li_token']='test';
$GLOBALS['requests']=[];$GLOBALS['responses']=[['code'=>200,'body'=>'{"id":"123_456"}']];
verify(ocsp_publish('fb',$p,$s)==='123_456','Facebook feed response');
verify(str_ends_with($GLOBALS['requests'][0][0],'/123/feed'),'Facebook feed endpoint');
$GLOBALS['responses']=[['code'=>201,'headers'=>['x-restli-id'=>'urn:li:share:123']]];
verify(ocsp_publish('li',$p,$s)==='urn:li:share:123','LinkedIn article post response');
$body=json_decode($GLOBALS['requests'][1][1]['body'],true);
verify($body['content']['article']['source']===$p['url']&&$body['author']===$s['li_id'],'LinkedIn article author and URL');
$GLOBALS['responses']=[new WP_Error('timeout','private details')];
$r=ocsp_request('https://example.org','test','POST',[],[],true);
verify($r->get_error_code()==='uncertain'&&!str_contains($r->get_error_message(),'private details'),'Ambiguous publish does not expose transport details');
$GLOBALS['responses']=[['code'=>429,'body'=>'{"error":{"code":4}}']];
verify(ocsp_request('https://example.org','test','POST',[],[],true)->get_error_code()==='api','Definite rate limit is retryable manually');
$GLOBALS['responses']=[['code'=>503]];
verify(ocsp_request('https://example.org','test','POST',[],[],true)->get_error_code()==='uncertain','Server failure treated as uncertain');
verify(ocsp_next_due('blog',0,1000)===1000,'New blog connection due immediately');
verify(ocsp_next_due('service',0,1000)===173800,'First service due after 48 hours');
verify(ocsp_next_due('blog',19000,2000)===19000,'Saving again does not reset blog deadline');
verify(ocsp_next_due('service',173800,2000)===173800,'Service deadline persists');
$s['fb_id']='111'; $key=ocsp_due_key('fb',$s); $s['fb_id']='222';
verify($key!==ocsp_due_key('fb',$s),'New account has independent deadline');
verify(ocsp_schedules([])['ocsp_minute']['interval']===60,'Minute scheduler heartbeat');
echo "$checks checks passed.\n";
