<?php
defined('ABSPATH') || exit;

function wme_canvas(int $w,int $h,bool $im) {
    if ($w<1 || $h<1 || $w*$h>4000000) throw new RuntimeException('浮水印超過安全尺寸');
    if ($im) {
        $layer=new Imagick();
        $layer->newImage($w,$h,'transparent','png');
        return $layer;
    }
    $layer=imagecreatetruecolor($w,$h);
    imagealphablending($layer,false);
    imagesavealpha($layer,true);
    imagefill($layer,0,0,0x7f000000);
    return $layer;
}

function wme_decode(string $bytes,bool $im) {
    if ($im) {
        $img=new Imagick();
        $img->readImageBlob($bytes);
        if ($img->getNumberImages()!==1 || $img->getImageColorspace()===Imagick::COLORSPACE_CMYK) throw new RuntimeException('略過多影格或 CMYK 圖片');
        $img->stripImage();
        return $img;
    }
    $img=imagecreatefromstring($bytes);
    if (!$img) throw new RuntimeException('無法解碼');
    imagepalettetotruecolor($img);
    imagealphablending($img,false);
    imagesavealpha($img,true);
    return $img;
}

function wme_scale($img,int $w,int $h,bool $im) {
    if ($im) {
        $img->resizeImage($w,$h,Imagick::FILTER_LANCZOS,1);
        return $img;
    }
    $next=imagescale($img,$w,$h,IMG_BILINEAR_FIXED);
    imagealphablending($next,false);
    imagesavealpha($next,true);
    return $next;
}

function wme_stamp($img,int $w,int $h,array $s,bool $im): void {
    $factor=$s['scale']?$w/1200:1;
    $px=static function($value)use($factor){return (int)round($factor*$value);};
    $size=max(8,min(360,$px($s['size'])));
    $gap=$px($s['margin']);
    $lw=$lh=$tw=$th=0;
    if ($s['logo']) {
        $path=wutm_media_local_file((string)get_attached_file($s['logo']));
        if (!$path || get_post_type($s['logo'])!=='attachment') throw new RuntimeException('無法讀取 Logo');
        wme_guard($path);
        [$a,$b]=getimagesize($path);
        if ($a*$b>4000000) throw new RuntimeException('請使用較小的 Logo');
        $lw=max(1,min($w,$px($s['width'])));
        $lh=max(1,(int)round($lw*$b/$a));
        if ($lh>$h) throw new RuntimeException('Logo 過高');
        $logo=wme_scale(wme_decode(file_get_contents($path),$im),$lw,$lh,$im);
    }
    $draw=null;
    $text=$s['text'];
    if ($text!=='') {
        $font=wme_fonts()[$s['font']]??'';
        if (!$font || !is_readable($font)) throw new RuntimeException('找不到已授權字型');
        if ($im) {
            $draw=new ImagickDraw();
            $draw->setFont($font);
            $draw->setFontSize($size);
            $metrics=$img->queryFontMetrics($draw,$text);
            $tw=(int)ceil($metrics['textWidth']);
            $th=(int)ceil($metrics['ascender']-$metrics['descender']);
            $baseline=(int)ceil($metrics['ascender']);
        } else {
            $box=imagettfbbox($size*.75,0,$font,$text);
            if (!$box) throw new RuntimeException('字型無法繪製');
            $tw=$box[2]-$box[0];
            $th=$box[1]-$box[7];
            $baseline=-$box[7];
        }
    }
    if (!$lw && !$tw) throw new RuntimeException('請輸入文字或指定 Logo');
    $x=8+$lw+($lw && $tw?12:0);
    $a=$x+$tw+8;
    $b=max($lh,$th)+16;
    $layer=wme_canvas($a,$b,$im);
    if ($lw) {
        $top=(int)(($b-$lh)/2);
        if ($im) $layer->compositeImage($logo,Imagick::COMPOSITE_OVER,8,$top);
        else imagecopy($layer,$logo,8,$top,0,0,$lw,$lh);
    }
    if ($tw) {
        $y=(int)(($b-$th)/2)+$baseline;
        $paint=static function($dx,$dy,$color)use($layer,$im,$draw,$font,$text,$x,$y,$size){
            if ($im) {
                $draw->setFillColor($color);
                $layer->annotateImage($draw,$x+$dx,$y+$dy,0,$text);
            } else {
                if (!imagettftext($layer,$size*.75,0,$x+$dx,$y+$dy,hexdec(substr($color,1)),$font,$text)) throw new RuntimeException('文字繪製失敗');
            }
        };
        if ($s['shadow']) $paint(2,3,'#303030');
        $r=$s['stroke'];
        if ($r) foreach ([-$r,0,$r] as $i) foreach ([-$r,0,$r] as $j) $paint($i,$j,'#111111');
        $paint(0,0,$s['color']);
    }
    if ($im) {
        $layer->evaluateImage(Imagick::EVALUATE_MULTIPLY,$s['opacity']/100,Imagick::CHANNEL_ALPHA);
        if ($s['angle']) $layer->rotateImage('transparent',-$s['angle']);
        $layer->setImagePage(0,0,0,0);
        $a=$layer->getImageWidth(); $b=$layer->getImageHeight();
    } else {
        for ($i=0;$i<$a;$i++) for ($j=0;$j<$b;$j++) {
            $c=imagecolorat($layer,$i,$j);
            $alpha=127-(int)round((127-($c>>24))*$s['opacity']/100);
            imagesetpixel($layer,$i,$j,($alpha<<24)|($c&0xffffff));
        }
        if ($s['angle']) $layer=imagerotate($layer,$s['angle'],0x7f000000);
        $a=imagesx($layer); $b=imagesy($layer);
        imagealphablending($img,true);
    }
    $ratio=min(1,$w/$a,$h/$b);
    if ($ratio<1) $layer=wme_scale($layer,$a=max(1,(int)($a*$ratio)),$b=max(1,(int)($b*$ratio)),$im);
    $pos=$s['position'];
    $left=$pos==='xy'?($w-$a)*$s['x']/100:($pos[1]==='l'?$gap:($pos[1]==='r'?$w-$a-$gap:($w-$a)/2));
    $top=$pos==='xy'?($h-$b)*$s['y']/100:($pos[0]==='t'?$gap:($pos[0]==='b'?$h-$b-$gap:($h-$b)/2));
    $count=0;
    for ($j=$s['tile']?0:(int)max(0,min($top,$h-$b));$j<$h;$j+=$s['tile']?$b+$gap:$h) {
        for ($i=$s['tile']?0:(int)max(0,min($left,$w-$a));$i<$w;$i+=$s['tile']?$a+$gap:$w) {
            if (++$count>1200) throw new RuntimeException('平鋪過密');
            if ($im) $img->compositeImage($layer,Imagick::COMPOSITE_OVER,$i,$j);
            else imagecopy($img,$layer,$i,$j,0,0,$a,$b);
        }
    }
}

function wme_render(string $bytes,array $s,bool $mark,string $format,bool $preview=false): string {
    [$w,$h]=getimagesizefromstring($bytes);
    if ($w*$h>24000000 || max($w,$h)>12000 || !in_array($format,['jpeg','png','webp'],true)) throw new RuntimeException('不支援的圖片');
    [$icc,$fields]=wme_profiles($bytes);
    $im=class_exists('Imagick') && Imagick::queryFormats(strtoupper($format)) && apply_filters('wutm_media_imagick',true);
    $img=wme_decode($bytes,$im);
    $orientation=$fields[274]??1;
    if (in_array($orientation,[2,4,5,7],true)) {
        if ($im) $img->flopImage(); else imageflip($img,IMG_FLIP_HORIZONTAL);
    }
    $angle=[3=>180,4=>180,5=>90,6=>-90,7=>-90,8=>90][$orientation]??0;
    if ($angle) {
        if ($im) $img->rotateImage('transparent',-$angle);
        else $img=imagerotate($img,$angle,0x7f000000);
        if (abs($angle)===90) [$w,$h]=[$h,$w];
    }
    if ($s['resize_enabled']) {
        $ratio=min(1,($s['max_width']?:$w)/$w,($s['max_height']?:$h)/$h);
        if ($ratio<1) $img=wme_scale($img,$w=max(1,(int)round($w*$ratio)),$h=max(1,(int)round($h*$ratio)),$im);
    }
    if ($mark) wme_stamp($img,$w,$h,$s,$im);
    if ($preview) {
        $ratio=min(1,960/max($w,$h));
        if ($ratio<1) $img=wme_scale($img,max(1,(int)round($w*$ratio)),max(1,(int)round($h*$ratio)),$im);
    }
    if ($im) {
        $img->setImageFormat($format==='png'?'PNG32':$format);
        $img->setImageCompressionQuality($s['quality']);
        $out=$img->getImageBlob();
    } else {
        imagesavealpha($img,true);
        ob_start();
        try {
            $ok=$format==='png'?imagepng($img):($format==='webp'?imagewebp($img,null,$s['quality']):imagejpeg($img,null,$s['quality']));
            $out=ob_get_contents();
        } finally { ob_end_clean(); }
        if (!$ok) throw new RuntimeException('圖片編碼失敗');
    }
    unset($img);
    if (!$preview) $out=wme_attach_profiles($out,$icc,wme_exif($fields,$s));
    if ((getimagesizefromstring($out)['mime']??'')!=='image/'.$format) throw new RuntimeException('輸出驗證失敗');
    return $out;
}
