<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/php/src/Support/ZipSafety.php';
use DigiOps\Support\ZipSafety;
if(!class_exists('ZipArchive'))throw new RuntimeException('ZIP_EXTENSION_MISSING');
foreach(['normal/file.txt'=>false,'../escape'=>true,'folder/../escape'=>true,'C:/escape'=>true] as $name=>$bad){
    $path=tempnam(sys_get_temp_dir(),'zip-test');
    $zip=new ZipArchive();$zip->open($path,ZipArchive::OVERWRITE);$zip->addFromString($name,'test');$zip->close();
    $zip->open($path);$rejected=false;
    try{ZipSafety::validate($zip,sys_get_temp_dir());}catch(RuntimeException $e){$rejected=true;}
    $zip->close();unlink($path);
    if($bad!==$rejected)throw new RuntimeException('ZIP_SAFETY_REGRESSION:'.$name);
}
echo "ZipSafetyTest PASS\n";
