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
        $categories=ServiceCategory::query()->where('centre_id',$site->centre_id)->where('is_general',false)
            ->select(['id','name'])->orderBy('name')->limit(100)
            ->with(['topics'=>fn($q)=>$q->where('is_active',true)->select(['id','category_id','name'])->orderBy('name')])->get();
        return ['apiVersion'=>1,'site'=>$site->publicSettings(),'design'=>app(\App\Services\Mind2\DesignLibrary::class)->published($site),'categories'=>$categories->map(fn($c)=>[
            'id'=>$c->id,'name'=>$c->name,'topics'=>$c->topics->map(fn($t)=>['id'=>$t->id,'name'=>$t->name])->values(),
        ])->values()];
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
