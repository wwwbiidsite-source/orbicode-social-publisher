<?php
define('ABSPATH',__DIR__);
require __DIR__.'/../includes/cover.php';
function ensure($ok,$label) { if (!$ok) throw new RuntimeException($label); }
$font=__DIR__.'/../includes/assets/Manrope.ttf';
foreach (['Технічна підтримка сайту','Їжак, Європа і Ґанок — українські літери',str_repeat('Дуже довгий заголовок з перенесенням слів ',6),str_repeat('Й',75)] as $title) {
    [$pt,$lines,$line]=ocsp_layout($title,$font);
    ensure(count($lines)*$line<=670,'Height');
    ensure(implode('',array_map(fn($l)=>str_replace(' ','',$l),$lines))===str_replace(' ','',$title),'Full title');
    foreach ($lines as $l) ensure(ocsp_width($l,$font,$pt)<=920,'Width');
}
$source=tempnam(sys_get_temp_dir(),'ocsp');
$out=tempnam(sys_get_temp_dir(),'ocsp');
try {
    imagejpeg(imagecreatetruecolor(1536,1024),$source);
    $hash=hash_file('sha256',$source);
    ensure(ocsp_render($source,'Як підготувати сайт до Google та AI-пошуку',$out),'Render');
    ensure(hash_file('sha256',$source)===$hash,'Original remains intact');
    ensure(array_slice(getimagesize($out),0,3)===[1080,1350,IMAGETYPE_JPEG],'Portrait JPEG');
    ensure(filesize($out)>12000 && filesize($out)<8000000,'JPEG bounds');
} finally { unlink($source); unlink($out); }
// Real GD handoff through the same code paths as Cron, with no live network.
require __DIR__.'/smoke.php';
function wp_attachment_is_image($id){return $id===42;}
function get_attached_file($id){return $GLOBALS['photo'];}
function wp_upload_dir(){return ['basedir'=>$GLOBALS['tmpDir'],'baseurl'=>'https://example.org/uploads'];}
function wp_mkdir_p($dir){return is_dir($dir)||mkdir($dir);}
function trailingslashit($path){return rtrim($path,'/').'/';}
function wp_http_validate_url($url){return true;}
function wp_parse_url($url,$component){return parse_url($url,$component);}
$tmpDir=sys_get_temp_dir().'/ocsp-'.bin2hex(random_bytes(8));
mkdir($tmpDir.'/ocsp-media',0700,true);
$photo=$tmpDir.'/original.jpg';
imagejpeg(imagecreatetruecolor(1120,780),$photo);
$base=$tmpDir.'/ocsp-media/42-'.substr(hash('sha256',$photo.'|'.filemtime($photo).'|'.filesize($photo)),0,16).'.jpg';
copy($photo,$base);
try {
    $payload=['image'=>42,'title'=>'Сайт українською','description'=>'Перевірка','tags'=>'#Сайт','url'=>'https://orbicode.org/'];
    $cover=ocsp_cover($payload);
    ensure(is_array($cover) && is_file($cover['file']),'Render to uploads');
    $s=ocsp_defaults();
    $s['fb_id']='111312870699462'; $s['ig_id']='456'; $s['fb_token']=$s['ig_token']='fixture';
    $identity=['code'=>200,'body'=>'{"id":"111312870699462","username":"orbicodeorg","category":"Business"}'];
    $requests=[];
    $responses=[$identity,['code'=>200,'body'=>'{"post_id":"published"}']];
    ensure(ocsp_publish('fb',$payload,$s)==='published' && $requests[1][1]['body']['url']===$cover['url'],'Facebook uses preview JPEG');
    $requests=[];
    $responses=[$identity,['code'=>200,'body'=>'{"instagram_business_account":{"id":"456","username":"orbicode_org"}}'],['code'=>200,'body'=>'{"id":"987"}'],['code'=>200,'body'=>'{"status_code":"FINISHED"}'],['code'=>200,'body'=>'{"id":"posted"}']];
    ensure(ocsp_publish('ig',$payload,$s)==='posted' && $requests[2][1]['body']['image_url']===$cover['url'],'Instagram uses same preview');
    $payload['title']='Оновлена назва';
    ensure(ocsp_cover($payload)['url']!==$cover['url'],'Title invalidates cache');
} finally {
    foreach (glob($tmpDir.'/ocsp-media/*') as $path) unlink($path);
    unlink($photo); rmdir($tmpDir.'/ocsp-media'); rmdir($tmpDir);
}
echo "Cover checks passed.\n";
