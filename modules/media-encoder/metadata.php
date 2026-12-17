<?php
defined('ABSPATH') || exit;

// Read container metadata, never copy opaque EXIF blocks into sanitized files.
function wme_profiles(string $bytes): array {
    $type = getimagesizefromstring($bytes)[2];
    $icc = $exif = '';
    $n = strlen($bytes);
    if ($type===IMAGETYPE_JPEG) {
        for ($p=2; $p+4<$n && $bytes[$p]==="\xff"; $p+=2+$len) {
            if ($bytes[$p+1]==="\xda") break;
            $len = unpack('n',substr($bytes,$p+2,2))[1];
            if ($len<2 || $p+2+$len>$n) throw new RuntimeException('JPEG 標記異常');
            $part = substr($bytes,$p+4,$len-2);
            if (strpos($part,"Exif\0\0")===0) $exif = substr($part,6);
            if (strpos($part,"ICC_PROFILE\0")===0) $icc .= substr($part,14);
        }
    } elseif ($type===IMAGETYPE_WEBP || $type===IMAGETYPE_PNG) {
        $png = $type===IMAGETYPE_PNG;
        for ($p=$png?8:12; $p+8<=$n; $p+=8+$len+($png?4:$len%2)) {
            $len = unpack($png?'N':'V',substr($bytes,$p+($png?0:4),4))[1];
            $name = substr($bytes,$p+($png?4:0),4);
            if (in_array($name,['eXIf','EXIF','ICCP','iCCP'],true)) {
                $part = substr($bytes,$p+8,$len);
                if ($name==='iCCP') {
                    $icc = gzuncompress(substr($part,strpos($part,"\0")+2),4194304);
                    if (!$icc) throw new RuntimeException('色彩設定檔無法讀取');
                } elseif ($name==='ICCP') $icc=$part;
                else $exif = strpos($part,"Exif\0\0")===0 ? substr($part,6) : $part;
            }
        }
    }
    $fields = [];
    if ($exif!=='') {
        $little = substr($exif,0,2)==='II';
        $read = static function($offset,$size=2) use ($little,$exif) {
            if ($offset<0 || $offset+$size>strlen($exif)) throw new RuntimeException('EXIF 無法讀取');
            return unpack($size===2?($little?'v':'n'):($little?'V':'N'),substr($exif,$offset,$size))[1];
        };
        if ($read(2)!==42) throw new RuntimeException('EXIF 格式錯誤');
        $offset=$read(4,4);
        for ($level=0;$level<2 && $offset;$level++) {
            $count=$read($offset);
            $next=0;
            for ($i=0;$i<$count;$i++) {
                $p=$offset+2+12*$i;
                $tag=$read($p);
                if ($tag===34665) $next=$read($p+8,4);
                if ($tag===274) $fields[$tag]=$read($p+8);
                if (!in_array($tag,[272,306,315,33432,36867,36868],true) || $read($p+2)!==2) continue;
                $len=$read($p+4,4);
                if ($len>0 && $len<=4096) $fields[$tag]=rtrim(substr($exif,$len<=4?$p+8:$read($p+8,4),$len),"\0");
            }
            $offset=$next;
        }
    }
    return [$icc,$fields];
}

function wme_exif(array $fields,array $s): string {
    unset($fields[274]);
    if ($s['privacy']) {
        if (!$s['camera']) unset($fields[272]);
        if (!$s['date']) unset($fields[306],$fields[36867],$fields[36868]);
    }
    if (!$fields) return '';
    $dates=array_intersect_key($fields,[36867=>1,36868=>1]);
    $main=array_diff_key($fields,$dates);
    if ($dates) $main[34665]=14+12*(count($main)+1);
    $start=8+12*(count($main)+count($dates))+($dates?12:6);
    $head="II*\0".pack('V',8);
    $body='';
    foreach ([$main,$dates] as $entries) {
        if (!$entries) continue;
        ksort($entries);
        $head.=pack('v',count($entries));
        foreach ($entries as $tag=>$value) {
            if ($tag===34665) { $head.=pack('vvVV',$tag,4,1,$value); continue; }
            $value.="\0";
            $head.=pack('vvV',$tag,2,strlen($value));
            if (strlen($value)<=4) $head.=str_pad($value,4,"\0");
            else {
                $head.=pack('V',$start+strlen($body));
                $body.=$value.(strlen($value)%2?"\0":'');
            }
        }
        $head.=pack('V',0);
    }
    return $head.$body;
}

function wme_attach_profiles(string $out,string $icc,string $exif): string {
    if (!$icc && !$exif) return $out;
    [$w,$h,$type]=getimagesizefromstring($out);
    $extra='';
    if ($type===IMAGETYPE_JPEG) {
        if ($exif) $extra.="\xff\xe1".pack('n',strlen($exif)+8)."Exif\0\0".$exif;
        $parts=str_split($icc,65000);
        foreach ($parts as $i=>$part) $extra.="\xff\xe2".pack('n',strlen($part)+16)."ICC_PROFILE\0".chr($i+1).chr(count($parts)).$part;
        return substr_replace($out,$extra,2,0);
    }
    if ($type===IMAGETYPE_PNG) {
        foreach (['iCCP'=>$icc?"ICC\0\0".gzcompress($icc):'','eXIf'=>$exif] as $name=>$data)
            if ($data) $extra.=pack('N',strlen($data)).$name.$data.pack('N',crc32($name.$data));
        return substr_replace($out,$extra,33,0);
    }
    if ($type!==IMAGETYPE_WEBP) throw new RuntimeException('無法保留色彩設定檔');
    $chunk=static function($tag,$data){return $data?$tag.pack('V',strlen($data)).$data.(strlen($data)%2?"\0":''):'';};
    $raw=substr($out,12);
    $flags=($icc?32:0)|($exif?8:0);
    if (substr($raw,0,4)==='VP8X') { $flags|=ord($raw[8])&16; $raw=substr($raw,18); }
    elseif (substr($raw,0,4)==='VP8L' && (ord($raw[12])&16)) $flags|=16;
    $payload='WEBP'.$chunk('VP8X',pack('V',$flags).substr(pack('V',$w-1),0,3).substr(pack('V',$h-1),0,3))
        .$chunk('ICCP',$icc).$raw.$chunk('EXIF',$exif);
    return 'RIFF'.pack('V',strlen($payload)).$payload;
}
