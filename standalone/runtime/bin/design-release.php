<?php
// Import only a new published design for the same site. Connection and sessions are untouched.
$base=dirname(__DIR__);$private=$base.'/storage/app/private';$lock=fopen($private.'/design.lock','c+');if(!$lock||!flock($lock,LOCK_EX))exit(1);
function pointer($path,$value){$tmp=tempnam(dirname($path),'release-');file_put_contents($tmp,$value);chmod($tmp,0600);if(!rename($tmp,$path))throw new RuntimeException('Pointer write failed');}
try{
 $active=$private.'/active-design';$previous=$private.'/previous-design';$old=is_file($active)?trim(file_get_contents($active)):'initial';
 if(($argv[1]??'')==='rollback'){$next=is_file($previous)?trim(file_get_contents($previous)):'initial';if($next!=='initial'&&(!preg_match('/^[a-f0-9]{64}$/D',$next)||!is_file($private.'/releases/'.$next.'/site.json')))throw new RuntimeException('Invalid rollback');pointer($active,$next);pointer($previous,$old);echo "Rolled back design\n";exit;}
 if(($argv[1]??'')!=='upgrade'||!isset($argv[2]))throw new RuntimeException('Usage: php bin/design-release.php upgrade /extracted-package OR rollback');
 $from=realpath($argv[2]);$raw=file_get_contents($from.'/site.json');$next=json_decode($raw,true,512,JSON_THROW_ON_ERROR);$initial=json_decode(file_get_contents($base.'/site.json'),true,512,JSON_THROW_ON_ERROR);$manifest=json_decode(file_get_contents($from.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
 foreach(['format','runtimeVersion','slug','parentBase'] as $k)if($next[$k]!==$initial[$k])throw new RuntimeException('Different site or incompatible format');
 if(!hash_equals($manifest['files']['site.json']??'',hash('sha256',$raw)))throw new RuntimeException('Invalid design checksum');
 $id=hash('sha256',$raw);$target=$private.'/releases/'.$id;if(!is_dir($target.'/media'))mkdir($target.'/media',0700,true);foreach($next['media'] as $media=>$mime){if(!preg_match('/^[a-f0-9-]{36}$/D',$media)||!in_array($mime,['image/png','image/jpeg','image/webp','image/gif'],true))throw new RuntimeException('Invalid media');$file=$from.'/media/'.$media;if(!is_file($file)||!hash_equals($manifest['files']['media/'.$media]??'',hash_file('sha256',$file)))throw new RuntimeException('Invalid media checksum');if(!copy($file,$target.'/media/'.$media))throw new RuntimeException('Media copy failed');}
 pointer($target.'/site.json',$raw);pointer($previous,$old);pointer($active,$id);echo "Installed design ".$id."\n";
}finally{flock($lock,LOCK_UN);fclose($lock);}
