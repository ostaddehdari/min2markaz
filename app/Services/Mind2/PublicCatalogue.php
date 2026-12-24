<?php
namespace App\Services\Mind2;
use App\Models\{CentreSite,ServiceCategory,ServiceTopic,User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB,Cache};
final class PublicCatalogue {
 public function categories(CentreSite $site):array{
  $rows=ServiceCategory::where('centre_id',$site->centre_id)->where('is_general',false)->select(['id','name'])->orderBy('name')->limit(100)
   ->with(['topics'=>fn($q)=>$q->where('is_active',true)->select(['id','category_id','name','session_minutes','price','allowed_modes'])->orderBy('name')])->get();
  $data=$rows->map(fn($c)=>['id'=>$c->id,'name'=>$c->name,'topics'=>$c->topics->map(fn($t)=>['id'=>$t->id,'name'=>$t->name,'minutes'=>(int)$t->session_minutes,'basePrice'=>(int)$t->price,'modes'=>$t->allowed_modes?:['in_person']])->values()->all()])->values()->all();
  return Cache::remember('mind2:site:'.$site->id.':catalog:'.hash('sha256',json_encode($data,JSON_THROW_ON_ERROR)),30,fn()=>$data);
 }
 public function topic(CentreSite $site,int $id):ServiceTopic{return ServiceTopic::whereKey($id)->where('is_active',true)->whereHas('category',fn($q)=>$q->where('centre_id',$site->centre_id)->where('is_general',false))->firstOrFail();}
 public function counselorQuery(CentreSite $site):Builder{
  return User::query()->where('status','active')->where('is_active',true)
   ->whereHas('staffProfile',fn($q)=>$q->where('is_public',true))
   ->whereHas('roleAssignments',fn($q)=>$q->where('centre_id',$site->centre_id)->whereHas('role',fn($r)=>$r->where('slug','counselor')->where('is_active',true)));
 }
 public function counselorRows(CentreSite $site,?int $topic=null,?string $q=null,?string $mode=null,?int $branch=null):Builder{
  return $this->counselorQuery($site)->with('staffProfile')
   ->when($topic,fn($b)=>$b->whereExists(fn($m)=>$m->selectRaw('1')->from('counselor_topics')->whereColumn('user_id','users.id')->where('centre_id',$site->centre_id)->where('topic_id',$topic)->where('is_active',true)))
   ->when($q,fn($b)=>$b->where(fn($w)=>$w->where('name','like','%'.$q.'%')->orWhere('first_name','like','%'.$q.'%')->orWhere('last_name','like','%'.$q.'%')))
   ->when($branch,fn($b)=>$b->whereHas('roleAssignments',fn($r)=>$r->where('centre_id',$site->centre_id)->where(fn($w)=>$w->whereNull('branch_id')->orWhere('branch_id',$branch))->whereHas('role',fn($w)=>$w->where('slug','counselor')->where('is_active',true))))
   ->when($mode,fn($b)=>$b->whereHas('staffProfile',fn($p)=>$p->whereJsonContains('session_modes',$mode)))->orderBy('users.id');
 }
 public function profile(CentreSite $site,User $u,bool $detail=false):array{
  $p=$u->staffProfile;
  $topics=DB::table('counselor_topics as m')->join('service_topics as t','t.id','=','m.topic_id')->join('service_categories as c','c.id','=','t.category_id')->where('m.centre_id',$site->centre_id)->where('c.centre_id',$site->centre_id)->where('c.is_general',false)->where('m.user_id',$u->id)->where('m.is_active',true)->where('t.is_active',true)->orderBy('t.name')->get(['t.id','t.name'])->all();
  $data=['id'=>$u->id,'name'=>$u->display_name,'title'=>$p->public_title?:$p->job_title,'specialty'=>$p->specialty,'bio'=>$p->short_bio,'modes'=>$p->session_modes??[],'topics'=>$topics];
  if($detail)$data+=['biography'=>$p->biography,'education'=>$p->education,'experience'=>$p->experience,'approach'=>$p->therapeutic_approach,'languages'=>$p->languages??[],'notice'=>$p->booking_notice];
  return $data;
 }
 public function assessments(CentreSite $site):array{
  return collect(app(\App\Services\AssessmentCatalog::class)->products($site->centre_id))->filter(fn($p)=>$p['active'])->take(60)->map(fn($p)=>array_intersect_key($p,array_flip(['id','kind','title','category','description','price','currency','estimated_minutes'])))->values()->all();
 }
}
