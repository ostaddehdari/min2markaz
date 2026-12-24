<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\CentreSite;
use App\Services\Mind2\CentreSiteAccess;
use App\Services\Mind2\SiteDesignOptions;
use Illuminate\Http\Request;
class DesignOptionsController extends Controller{
 private function site(Request $r,Centre $centre,int $site,CentreSiteAccess $a):CentreSite{abort_unless($a->manage($r->user(),$centre),403);return $centre->sites()->findOrFail($site);}
 public function show(Request $r,Centre $centre,int $site,CentreSiteAccess $a,SiteDesignOptions $design){return response()->json($design->get($this->site($r,$centre,$site,$a)))->header('Cache-Control','no-store');}
 public function update(Request $r,Centre $centre,int $site,CentreSiteAccess $a,SiteDesignOptions $design){$s=$this->site($r,$centre,$site,$a);$d=$r->validate(['version'=>'required|integer|min:0','options'=>'required|array']);return response()->json($design->save($s,(int)$d['version'],$d['options']))->header('Cache-Control','no-store');}
}
