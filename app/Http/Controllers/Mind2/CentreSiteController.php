<?php
namespace App\Http\Controllers\Mind2;

use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\CentreSite;
use App\Services\Mind2\CentreSiteAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Database\UniqueConstraintViolationException;

class CentreSiteController extends Controller
{
    public function store(Request $request,Centre $centre,CentreSiteAccess $access) {
        abort_unless($access->manage($request->user(),$centre),403);
        $data=$request->validate([
            'slug'=>['required','string','max:80','unique:centre_sites,slug',function($attribute,$value,$fail){if(!CentreSite::validSlug($value))$fail('شناسه سایت نامعتبر یا رزروشده است.');}],
            'settings'=>['required','array:title,description,primaryColor'],
            'settings.title'=>['required','string','max:140'],
            'settings.description'=>['nullable','string','max:500'],
            'settings.primaryColor'=>['nullable','regex:/^#[0-9a-fA-F]{6}$/D'],
        ]);
        try { $site=$centre->sites()->create(['slug'=>$data['slug'],'settings'=>$data['settings']]); }
        catch (UniqueConstraintViolationException $e) { abort(409,'شناسه سایت قبلاً ثبت شده است.'); }
        return response()->json(['id'=>$site->id,'slug'=>$site->slug,'status'=>$site->status],201);
    }
    public function update(Request $request,Centre $centre,int $site,CentreSiteAccess $access) {
        abort_unless($access->manage($request->user(),$centre),403);
        $record=$centre->sites()->findOrFail($site);
        $data=$request->validate([
            'status'=>['required',Rule::in(['draft','published','disabled'])],
            'settings'=>['required','array:title,description,primaryColor'],
            'settings.title'=>['required','string','max:140'],
            'settings.description'=>['nullable','string','max:500'],
            'settings.primaryColor'=>['nullable','regex:/^#[0-9a-fA-F]{6}$/D'],
        ]);
        $record->update(['status'=>$data['status'],'published_at'=>$data['status']==='published'?now():null,'settings'=>$data['settings']]);
        return response()->json(['id'=>$record->id,'slug'=>$record->slug,'status'=>$record->status]);
    }
    public function show(string $slug) {
        $site=CentreSite::query()->publiclyVisible()->with('centre')->where('slug',$slug)->firstOrFail();
        return response()->view('mind2.site',['site'=>$site])->header('Cache-Control','no-store');
    }
    public function page(string $slug,string $page,\App\Services\Mind2\DesignLibrary $library) {
        $site=CentreSite::query()->publiclyVisible()->with('centre')->where('slug',$slug)->firstOrFail();
        $design=$library->published($site);
        abort_unless(collect($design['documents'])->contains(fn($d)=>$d['kind']==='page'&&$d['slug']===$page),404);
        return response()->view('mind2.site',['site'=>$site])->header('Cache-Control','no-store');
    }
    public function session(Request $request,string $slug,CentreSiteAccess $access) {
        $site=CentreSite::query()->publiclyVisible()->where('slug',$slug)->firstOrFail();
        $user=$request->user();
        if (!$user) return response()->json(['authenticated'=>false])->header('Cache-Control','no-store');
        abort_unless($access->belongs($user,$site),403);
        return response()->json(['authenticated'=>true,'name'=>$user->display_name])->header('Cache-Control','no-store');
    }
}
