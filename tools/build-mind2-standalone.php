<?php
// Build only the public runtime, not the parent database, admin or credentials.
$root=dirname(__DIR__);$output=$argv[1]??$root.'/storage/app/private/mind2-standalone-template.zip';
if(!str_starts_with($output,'/'))$output=$root.'/'.$output;
$stage=sys_get_temp_dir().'/mind2-runtime-'.bin2hex(random_bytes(8));mkdir($stage,0700);
function copyTree(string $src,string $dst):void{if(!is_dir($dst))mkdir($dst,0755,true);foreach(new FilesystemIterator($src) as $f){$p=$dst.'/'.$f->getFilename();if($f->isLink())throw new RuntimeException('Symlink');if($f->isDir())copyTree($f->getPathname(),$p);else copy($f->getPathname(),$p);}}
function clearTree(string $dir):void{foreach(new FilesystemIterator($dir) as $f){if($f->isDir()&&!$f->isLink())clearTree($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
try{
 copyTree($root.'/standalone/runtime',$stage);
 $composer=json_decode(file_get_contents($root.'/composer.json'),true,512,JSON_THROW_ON_ERROR);unset($composer['scripts'],$composer['autoload-dev']);$composer['autoload']=['psr-4'=>['App\\'=>'app/']];file_put_contents($stage.'/composer.json',json_encode($composer,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));copy($root.'/composer.lock',$stage.'/composer.lock');
 foreach(['bootstrap/cache','storage/app/private','storage/framework/sessions','storage/framework/views','storage/framework/cache/data','storage/logs','media','public/mind2-build'] as $d)mkdir($stage.'/'.$d,0755,true);
 $manifest=json_decode(file_get_contents($root.'/public/mind2-build/manifest.json'),true,512,JSON_THROW_ON_ERROR);$selected=[];$files=[];
 $collect=function(string $key)use(&$collect,&$selected,&$files,$manifest){if(isset($selected[$key]))return;$chunk=$manifest[$key]??throw new RuntimeException('Missing runtime chunk');$selected[$key]=$chunk;foreach(array_merge([$chunk['file']],$chunk['css']??[],$chunk['assets']??[]) as $file)$files[$file]=true;foreach(array_merge($chunk['imports']??[],$chunk['dynamicImports']??[]) as $import)$collect($import);};
 $collect('resources/mind2-builder/frontend/main.jsx');
 foreach(array_keys($files) as $f){if(!preg_match('~^[a-zA-Z0-9_./-]+$~D',$f)||str_contains($f,'..'))throw new RuntimeException('Invalid asset');$target=$stage.'/public/mind2-build/'.$f;if(!is_dir(dirname($target)))mkdir(dirname($target),0755,true);copy($root.'/public/mind2-build/'.$f,$target);}
 copy($root.'/resources/mind2-builder/frontend/site-settings-runtime.js',$stage.'/public/mind2-build/assets/site-settings-runtime-v1.0.5.js');
 file_put_contents($stage.'/public/mind2-build/manifest.json',json_encode($selected,JSON_THROW_ON_ERROR));file_put_contents($stage.'/runtime-template.json','{"format":1,"runtimeVersion":"1.0.5"}');
 passthru('composer install --no-dev --no-scripts --prefer-dist --no-interaction --optimize-autoloader --working-dir='.escapeshellarg($stage),$code);if($code!==0)throw new RuntimeException('Composer failed');
 if(!is_dir(dirname($output)))mkdir(dirname($output),0755,true);
 $zip=new ZipArchive;if($zip->open($output,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('ZIP creation failed');
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $f){$path=substr($f->getPathname(),strlen($stage)+1);if($f->isLink())throw new RuntimeException('Unexpected symlink');if($f->isDir())$zip->addEmptyDir($path);else $zip->addFile($f->getPathname(),$path);}
 if(!$zip->close())throw new RuntimeException('ZIP write failed');echo "Runtime template built: ".$output."\n";
}finally{clearTree($stage);}
