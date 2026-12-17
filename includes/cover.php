<?php
if (!defined('ABSPATH')) exit;

function ocsp_width(string $text,string $font,int $pt): int {
    $box=imagettfbbox($pt,0,$font,$text);
    if (!$box) throw new RuntimeException('Font unavailable');
    return max($box[2],$box[4])-min($box[0],$box[6]);
}

// Wrap measured glyphs, keeping short prepositions with the following word.
function ocsp_layout(string $text,string $font): array {
    $text=trim(preg_replace('/\s+/u',' ',$text));
    if ($text==='' || strlen($text)>2400) throw new RuntimeException('Invalid title');
    $words=explode(' ',str_replace(['Google Ads','Google Shopping','Meta Ads'],['Google Ads','Google Shopping','Meta Ads'],$text));
    for ($pt=69;$pt>=18;$pt-=3) {
        $lines=[]; $row='';
        foreach ($words as $word) {
            $try=trim($row.' '.$word);
            if (ocsp_width($try,$font,$pt)<=920) { $row=$try; continue; }
            if ($row!=='' && preg_match('/^(.+) ([уіязвйа]|до|на|та|за|із|як)$/iu',$row,$m)
                && ocsp_width($m[2].' '.$word,$font,$pt)<=920) {
                $row=$m[1];
                $word=$m[2].' '.$word;
            }
            if ($row!=='') $lines[]=$row;
            $row=$word;
            if (ocsp_width($word,$font,$pt)>920) {
                $row='';
                foreach (preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY) as $char) {
                    if (ocsp_width($row.$char,$font,$pt)>920) { $lines[]=$row; $row=''; }
                    $row.=$char;
                }
            }
        }
        $lines[]=$row;
        $last=count($lines)-1;
        if ($last && ocsp_width($row,$font,$pt)<465) {
            $parts=explode(' ',$lines[$last-1]);
            while (count($parts)>1) {
                $candidate=end($parts).' '.$lines[$last];
                if (ocsp_width($candidate,$font,$pt)>710 || ocsp_width($lines[$last],$font,$pt)>440) break;
                array_pop($parts);
                $lines[$last-1]=implode(' ',$parts);
                $lines[$last]=$candidate;
            }
        }
        $lines=str_replace(' ',' ',$lines);
        $step=(int)ceil(1.57*$pt);
        $height=count($lines)*$step;
        if ($height<=670 && ($pt<=36 || $height<=540) &&
            ($pt<=36 || count($lines)<2 || ocsp_width($row,$font,$pt)>215)) return [$pt,$lines,$step];
    }
    throw new RuntimeException('Title does not fit');
}

function ocsp_render(string $file,string $title,string $dest): bool {
    $font=__DIR__.'/assets/Manrope.ttf';
    [$pt,$lines,$step]=ocsp_layout($title,$font);
    $src=imagecreatefromjpeg($file);
    $mark=imagecreatefrompng(__DIR__.'/assets/orbicode.png');
    if (!$src || !$mark) return false;
    $canvas=imagecreatetruecolor(1080,1350);
    $w=imagesx($src); $h=imagesy($src);
    $scale=max(1080/$w,1350/$h);
    $cw=(int)round(1080/$scale); $ch=(int)round(1350/$scale);
    imagecopyresampled($canvas,$src,0,0,intdiv($w-$cw,2),intdiv($h-$ch,2),1080,1350,$cw,$ch);
    unset($src);
    $top=1205-count($lines)*$step;
    for ($y=0;$y<1350;$y++) {
        $t=max(0,min(1,($y-$top+360)/680));
        $shade=.19+.68*$t*$t*(3-2*$t)+.53*max(0,1-$y/440)**1.6;
        $color=imagecolorallocatealpha($canvas,3,14,33,(int)round(127*(1-$shade)));
        imageline($canvas,0,$y,1079,$y,$color);
    }
    imagecopyresampled($canvas,$mark,80,102,0,0,264,(int)round(264*imagesy($mark)/imagesx($mark)),imagesx($mark),imagesy($mark));
    $white=imagecolorallocate($canvas,255,255,255);
    $blue=imagecolorallocate($canvas,30,141,233);
    imagefilledrectangle($canvas,80,$top-38,172,$top-31,$blue);
    foreach ($lines as $i=>$line) {
        if (!imagettftext($canvas,$pt,0,80,$top+$pt+6+$i*$step,$white,$font,$line)) return false;
    }
    return imagejpeg($canvas,$dest,90);
}

function ocsp_cover(array $payload) {
    if (!function_exists('imagettftext') || !function_exists('imagecreatefromjpeg')) {
        return new WP_Error('gd','Потрібен PHP GD із JPEG і FreeType.');
    }
    $base=ocsp_image((int)$payload['image']);
    if (is_wp_error($base)) return $base;
    $name='cover-'.substr(hash('sha256','v1|'.$base['file'].'|'.$payload['title']),0,32).'.jpg';
    $dir=dirname($base['file']);
    $dest=$dir.'/'.$name;
    if (!is_file($dest)) {
        $tmp=tempnam($dir,'ocsp-');
        if (!$tmp) return new WP_Error('cover','Немає доступу до каталогу обкладинок.');
        try {
            if (!ocsp_render($base['file'],$payload['title'],$tmp) || !filesize($tmp) || filesize($tmp)>8000000 ||
                !chmod($tmp,fileperms($base['file']) & 0666) || !rename($tmp,$dest)) {
                throw new RuntimeException('JPEG write failed');
            }
        } catch (Throwable $e) {
            return new WP_Error('cover','Не вдалося створити обкладинку. Перевірте GD, шрифт і довжину заголовка.');
        } finally {
            if (is_file($tmp)) unlink($tmp);
        }
    }
    return ['url'=>dirname($base['url']).'/'.$name,'file'=>$dest];
}
