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
    private function payload(CentreSite $site): array {
        // Explicit allowlist: never serialize Centre, Client, User or internal settings.
        $catalog=app(\App\Services\Mind2\PublicCatalogue::class);
        return ['apiVersion'=>1,'site'=>$site->publicSettings(),'options'=>app(\App\Services\Mind2\SiteDesignOptions::class)->get($site)['options'],'design'=>app(\App\Services\Mind2\DesignLibrary::class)->published($site),
            'categories'=>$catalog->categories($site),'assessments'=>$catalog->assessments($site),
            'counselors'=>$catalog->counselorRows($site)->limit(12)->get()->map(fn($u)=>$catalog->profile($site,$u))->values(),
            'branches'=>\App\Models\CentreBranch::where('centre_id',$site->centre_id)->where('is_active',true)->orderBy('name')->get(['id','name'])->map(fn($b)=>['id'=>$b->id,'name'=>$b->name])->values()];
    }
    public function catalog(string $slug) {
        return response()->json($this->payload($this->site($slug)))->header('Cache-Control','no-store');
    }
    public function connection(Request $request,string $slug) {
        $site=$this->site($slug);
        $token=$request->bearerToken();
        abort_unless(is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token),401);
        $credential=$site->credential()->first();
        abort_unless($credential?->verified_at && $credential->token_hash && $credential->token_expires_at?->isFuture()
            && hash_equals($credential->token_hash,hash('sha256',$token)),401);
        return response()->json(['connected'=>true,'scope'=>'catalogue:read','domain'=>$credential->domain]+$this->payload($site))->header('Cache-Control','no-store');
    }
}
