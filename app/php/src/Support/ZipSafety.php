<?php
declare(strict_types=1);
namespace DigiOps\Support;

final class ZipSafety {
    public static function validate(\ZipArchive $zip,string $target): void {
        if($zip->numFiles>100000) throw new \RuntimeException('ZIP_ENTRY_LIMIT');
        $total=0;
        $seen=[];
        for($i=0;$i<$zip->numFiles;$i++){
            $stat=$zip->statIndex($i);
            $raw=$zip->getNameIndex($i);
            if(!is_array($stat)||!is_string($raw)) throw new \RuntimeException('ZIP_INVALID_ENTRY');
            $name=rtrim($raw,'/');
            if($name==='' || str_contains($raw,'\\') || str_starts_with($raw,'/') || preg_match('#^[A-Za-z]:#',$raw)
                || preg_match('#(?:^|/)(?:\.{1,2})(?:/|$)#',$name) || str_contains($name,'//') || preg_match('/[\x00-\x1f\x7f]/',$name)) throw new \RuntimeException('ZIP_PATH_TRAVERSAL');
            if(isset($seen[$name])) throw new \RuntimeException('ZIP_DUPLICATE_ENTRY');
            $seen[$name]=true;
            $opsys=0;$attr=0;
            if($zip->getExternalAttributesIndex($i,$opsys,$attr) && $opsys===\ZipArchive::OPSYS_UNIX){
                $type=($attr>>16)&0170000;
                if(!in_array($type,[0,0100000,0040000],true)) throw new \RuntimeException('ZIP_SPECIAL_FILE_NOT_ALLOWED');
            }
            $size=(int)($stat['size']??-1);
            if($size<0 || $size>2147483648 || ($total+=$size)>4294967296) throw new \RuntimeException('ZIP_EXPANSION_LIMIT');
        }
        $free=@disk_free_space($target);
        if($free!==false && $total+67108864>$free) throw new \RuntimeException('ZIP_DISK_SPACE_LOW');
    }
}
