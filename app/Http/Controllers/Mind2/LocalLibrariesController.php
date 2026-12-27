<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\{Centre,CentreSite};
use App\Services\Mind2\{CentreSiteAccess,LocalLibraries,SiteDesignOptions};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
final class LocalLibrariesController extends Controller {
 public function index(Request $r,Centre $centre,int $site,LocalLibraries $lib,CentreSiteAccess $access){abort_unless($access->manage($r->user(),$centre),403);$s=$centre->sites()->findOrFail($site);return response()->json(['installed'=>$lib->installed($s),'canUpload'=>$r->user()->isSuperAdmin()]);}
 public function upload(Request $r,Centre $centre,int $site,string $library,LocalLibraries $lib){abort_unless($r->user()->isSuperAdmin(),403);$s=$centre->sites()->findOrFail($site);$entry=$lib->entry($library);abort_unless($entry,404);$r->validate(['file'=>'required|file|max:4096']);$f=$r->file('file');abort_unless(strtolower($f->getClientOriginalExtension())===$entry['kind'],422,'نوع فایل سازگار نیست.');$bytes=file_get_contents($f->getRealPath());abort_unless(is_string($bytes)&&strlen($bytes)>0&&mb_check_encoding($bytes,'UTF-8')&&!str_contains($bytes,"\0"),422,'فایل متنی معتبر نیست.');abort_unless(Storage::disk('local')->put($lib->path($s,$entry),$bytes),500);return response()->json(['installed'=>$lib->installed($s),'canUpload'=>true]);}
 public function asset(string $slug,string $library,LocalLibraries $lib,SiteDesignOptions $options){$s=CentreSite::publiclyVisible()->where('slug',$slug)->firstOrFail();$entry=$lib->entry($library);abort_unless($entry,404);$active=$options->published($s)['site']['libraries']??[];abort_unless(collect($active)->contains(fn($x)=>$x['id']===$library),404);$path=$lib->path($s,$entry);abort_unless(Storage::disk('local')->exists($path),404);return Storage::disk('local')->response($path,$entry['id'].'.'.$entry['kind'],['Content-Type'=>$entry['kind']==='css'?'text/css; charset=utf-8':'application/javascript; charset=utf-8','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'no-cache'],'inline');}
}
