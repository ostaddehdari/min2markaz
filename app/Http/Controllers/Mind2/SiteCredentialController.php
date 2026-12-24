<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\CentreSite;
use App\Models\CentreSiteCredential;
use App\Services\Mind2\CentreSiteAccess;
use App\Services\Mind2\DomainChallenge;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SiteCredentialController extends Controller
{
    private function owned(Request $request,Centre $centre,int $site,CentreSiteAccess $access): CentreSite {
        abort_unless($access->manage($request->user(),$centre),403);
        return $centre->sites()->findOrFail($site);
    }
    public function start(Request $request,Centre $centre,int $site,CentreSiteAccess $access,DomainChallenge $challenge) {
        $record=$this->owned($request,$centre,$site,$access);
        abort_if((bool)$centre->is_demo && !$request->user()->isSuperAdmin(),403);
        $data=$request->validate(['domain'=>'required|string|max:253']);
        try { $domain=$challenge->normalize($data['domain']); }
        catch(InvalidArgumentException) { return response()->json(['message'=>'دامنه مقصد نامعتبر است.'],422); }
        $secret=$challenge->randomSecret();
        try {
            $record->credential()->updateOrCreate([],['domain'=>$domain,'challenge_hash'=>$challenge->digest($secret),
                'challenge_expires_at'=>now()->addHours(24),'verified_at'=>null,'token_hash'=>null,'token_expires_at'=>null,'enrollment_hash'=>null,'enrollment_expires_at'=>null,'last_connected_at'=>null]);
        } catch(UniqueConstraintViolationException) { abort(409,'دامنه در سایت دیگری ثبت شده است.'); }
        app(\App\Services\Mind2\SiteDelivery::class)->audit($record,'domain_challenge',$request->user()->id,$domain);
        return response()->json(['name'=>$challenge->recordName($domain),'value'=>'mind2-site='.$secret,'expires_in'=>86400])->header('Cache-Control','no-store');
    }
    public function verify(Request $request,Centre $centre,int $site,CentreSiteAccess $access,DomainChallenge $challenge) {
        $record=$this->owned($request,$centre,$site,$access);
        abort_if((bool)$centre->is_demo && !$request->user()->isSuperAdmin(),403);
        $credential=$record->credential()->firstOrFail();
        abort_unless($credential->challenge_hash && $credential->challenge_expires_at?->isFuture(),409,'چالش منقضی شده است.');
        abort_unless($challenge->matches($credential->domain,$credential->challenge_hash),422,'رکورد TXT تأیید نشد.');
        $updated=$record->credential()->where('challenge_hash',$credential->challenge_hash)->where('domain',$credential->domain)
            ->where('challenge_expires_at','>',now())->update(['verified_at'=>now(),'challenge_hash'=>null,'challenge_expires_at'=>null]);
        abort_unless($updated===1,409);
        app(\App\Services\Mind2\SiteDelivery::class)->audit($record,'domain_verified',$request->user()->id,$credential->domain);
        return response()->json(['verified'=>true,'domain'=>$credential->domain]);
    }
    public function issue(Request $request,Centre $centre,int $site,CentreSiteAccess $access,DomainChallenge $challenge) {
        $record=$this->owned($request,$centre,$site,$access);
        abort_if((bool)$centre->is_demo && !$request->user()->isSuperAdmin(),403);
        abort_unless(CentreSite::query()->publiclyVisible()->whereKey($record->id)->exists(),409);
        $secret=$challenge->randomSecret();
        DB::transaction(function() use($record,$secret,$challenge) {
            $credential=$record->credential()->lockForUpdate()->firstOrFail();
            abort_unless($credential->verified_at,409,'ابتدا مالکیت دامنه را تأیید کنید.');
            $credential->update(['token_hash'=>$challenge->digest($secret),'token_expires_at'=>now()->addDays(90),'enrollment_hash'=>null,'enrollment_expires_at'=>null,'last_connected_at'=>null]);
        });
        app(\App\Services\Mind2\SiteDelivery::class)->audit($record,'token_issued',$request->user()->id);
        return response()->json(['token'=>$secret,'scope'=>'catalogue:read','expires_in'=>7776000])->header('Cache-Control','no-store');
    }
    public function revoke(Request $request,Centre $centre,int $site,CentreSiteAccess $access) {
        $record=$this->owned($request,$centre,$site,$access);
        $record->credential()->update(['token_hash'=>null,'token_expires_at'=>null,'enrollment_hash'=>null,'enrollment_expires_at'=>null,'last_connected_at'=>null]);
        app(\App\Services\Mind2\SiteDelivery::class)->audit($record,'token_revoked',$request->user()->id);
        return response()->noContent();
    }

    public function enrollment(Request $request,Centre $centre,int $site,CentreSiteAccess $access,DomainChallenge $challenge) {
        $record=$this->owned($request,$centre,$site,$access);
        abort_if((bool)$centre->is_demo && !$request->user()->isSuperAdmin(),403);
        abort_unless(CentreSite::publiclyVisible()->whereKey($record->id)->exists(),409);
        $secret=$challenge->randomSecret();
        $domain=DB::transaction(function()use($record,$secret,$challenge){
            $c=$record->credential()->lockForUpdate()->firstOrFail();abort_unless($c->verified_at,409);
            $c->update(['enrollment_hash'=>$challenge->digest($secret),'enrollment_expires_at'=>now()->addMinutes(30)]);
            return $c->domain;
        },3);
        app(\App\Services\Mind2\SiteDelivery::class)->audit($record,'enrollment_issued',$request->user()->id,$domain);
        return response()->json(['enrollment'=>$secret,'domain'=>$domain,'expires_in'=>1800])->header('Cache-Control','no-store');
    }
}
