<?php
namespace App\Services\Mind2;
use App\Models\CentreSite;
use Illuminate\Support\Facades\Storage;
final class LocalLibraries {
 public function catalog():array {return json_decode(file_get_contents(resource_path('mind2-builder/core/libraries.json')),true,512,JSON_THROW_ON_ERROR);}
 public function entry(string $id):?array {foreach($this->catalog() as $row)if($row['id']===$id)return $row;return null;}
 public function path(CentreSite $site,array $row):string{return 'mind2-libraries/'.$site->id.'/'.$row['id'].'.'.$row['kind'];}
 public function installed(CentreSite $site):array {return array_values(array_filter(array_map(function($r)use($site){$path=$this->path($site,$r);return Storage::disk('local')->exists($path)?array_merge($r,['bytes'=>Storage::disk('local')->size($path)]):null;},$this->catalog())));}
}
