<?php
namespace App\Http\Controllers\Mind2;

use App\Http\Controllers\Controller;
use App\Models\CentreSite;
use App\Models\ServiceCategory;
use Illuminate\Http\Request;

class SiteApiController extends Controller
{
    private function site(string $slug): CentreSite {
        return CentreSite::query()->publiclyVisible()->with('centre')->where('slug',$slug)->firstOrFail();
    }
    public function payload(CentreSite $site): array {
        // Explicit allowlist: never serialize Centre, Client, User or internal settings.
        $catalog=app(\App\Services\Mind2\PublicCatalogue::class);
        $options=app(\App\Services\Mind2\SiteDesignOptions::class)->published($site);
        $siteInfo=$site->publicSettings();
        if(trim((string)($options['site']['name']??''))!=='')$siteInfo['title']=$options['site']['name'];
        if(trim((string)($options['site']['description']??''))!=='')$siteInfo['description']=$options['site']['description'];
        return ['apiVersion'=>1,'site'=>$siteInfo,'options'=>$options,'design'=>app(\App\Services\Mind2\DesignLibrary::class)->published($site),
            'categories'=>$catalog->categories($site),'assessments'=>$catalog->assessments($site),
            'counselors'=>$catalog->counselorRows($site)->limit(12)->get()->map(fn($u)=>$catalog->profile($site,$u))->values(),
            'branches'=>\App\Models\CentreBranch::where('centre_id',$site->centre_id)->where('is_active',true)->orderBy('name')->get(['id','name'])->map(fn($b)=>['id'=>$b->id,'name'=>$b->name])->values()];
    }
    public function catalog(string $slug) {
        return response()->json($this->payload($this->site($slug)))->header('Cache-Control','no-store');
    }
    public function connection(Request $request,string $slug) {
        $site=$this->site($slug);
        $credential=app(\App\Services\Mind2\SiteDelivery::class)->credential($site,(string)$request->bearerToken(),$request->header('X-Mind2-Domain'));
        $credential->update(['last_connected_at'=>now()]);
        return response()->json(['connected'=>true,'scope'=>'catalogue:read','domain'=>$credential->domain]+$this->payload($site))->header('Cache-Control','no-store');
    }
}
