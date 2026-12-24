<?php

namespace App\Http\Controllers;

use App\Models\AppointmentSlot;
use App\Models\Assessment;
use App\Models\AssessmentAssignment;
use App\Models\Centre;
use App\Models\Client;
use App\Models\CommerceBookingIntent;
use App\Models\ExternalIdentity;
use App\Models\Role;
use App\Models\User;
use App\Services\AssessmentPortalService;
use App\Services\CommerceBookingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WordPressMarketplaceController extends Controller
{
    public function counselors(Request $request, Centre $centre)
    {
        $data = $request->validate(['featured' => 'nullable|boolean', 'limit' => 'nullable|integer|min:1|max:100', 'q'=>'nullable|string|max:100', 'topic_id'=>'nullable|integer', 'mode'=>'nullable|string|max:60', 'available'=>'nullable|boolean']);
        $users = $this->publicCounselors($centre)
            ->when($request->boolean('featured'), fn (Builder $query) => $query->whereHas('staffProfile', fn (Builder $profile) => $profile->where('is_featured', true)))
            ->when(!empty($data['q']), fn(Builder $query)=>$query->where(fn(Builder $names)=>$names->where('users.name','like','%'.$data['q'].'%')->orWhere('users.first_name','like','%'.$data['q'].'%')->orWhere('users.last_name','like','%'.$data['q'].'%')->orWhereRaw(DB::getDriverName()==='sqlite' ? "users.first_name || ' ' || users.last_name LIKE ?" : "CONCAT(users.first_name, ' ', users.last_name) LIKE ?", ['%'.$data['q'].'%'])))
            ->when(!empty($data['topic_id']), fn(Builder $query)=>$query->whereExists(fn($mapping)=>$mapping->selectRaw('1')->from('counselor_topics')->whereColumn('counselor_topics.user_id','users.id')->where('counselor_topics.centre_id',$centre->id)->where('counselor_topics.topic_id',$data['topic_id'])->where('counselor_topics.is_active',true)))
            ->when(!empty($data['mode']), fn(Builder $query)=>$query->whereHas('staffProfile',fn(Builder $profile)=>$profile->whereJsonContains('session_modes',$data['mode'])))
            ->when($request->boolean('available'), fn(Builder $query)=>$query->whereExists(fn($slots)=>$slots->selectRaw('1')->from('appointment_slots')->whereColumn('appointment_slots.counselor_id','users.id')->where('appointment_slots.centre_id',$centre->id)->where('appointment_slots.status','available')->where('appointment_slots.starts_at','>',now())->whereColumn('appointment_slots.booked_count','<','appointment_slots.capacity')))
            ->limit((int) ($data['limit'] ?? 100))->get();

        $publicUsers=$this->publicCounselors($centre)->get();
        $facets=DB::table('counselor_topics as mapping')->join('service_topics as topic','topic.id','=','mapping.topic_id')
            ->where('mapping.centre_id',$centre->id)->where('mapping.is_active',true)->where('topic.is_active',true)
            ->whereIn('mapping.user_id',$publicUsers->modelKeys())->select('topic.id','topic.name')->distinct()->orderBy('topic.name')->get();
        return response()->json(['data' => $users->map(fn (User $user) => $this->counselorPayload($user, false))->values(), 'meta'=>['topics'=>$facets,'session_modes'=>$publicUsers->flatMap(fn($user)=>$user->staffProfile->session_modes??[])->unique()->values()]]);
    }

    public function counselor(Centre $centre, string $slug)
    {
        $query = $this->publicCounselors($centre);
        if (ctype_digit($slug)) {
            $user = $query->whereKey((int) $slug)->firstOrFail();
        } else {
            $user = (clone $query)->whereHas('staffProfile', fn (Builder $profile) => $profile->where('public_slug', $slug))->first();
            if (! $user) {
                $matches = $query->get()->filter(fn (User $candidate) => $candidate->display_name === $slug)->values();
                abort_if($matches->count() > 1, 409, 'نام مشاور تکراری است؛ از شناسه یا نامک استفاده کنید.');
                $user = $matches->first();
                abort_unless($user, 404);
            }
        }

        return response()->json(['data' => $this->counselorPayload($user, true)]);
    }

    public function assessmentCatalog(Centre $centre)
    {
        return response()->json(['data'=>collect(app(\App\Services\AssessmentCatalog::class)->products($centre->id))->filter(fn($p)=>$p['active'])->values(),'categories'=>app(\App\Services\AssessmentCategories::class)->rows($centre->id)])->header('Cache-Control','no-store');
    }
    public function assessmentProducts(Centre $centre){return response()->json(['centre_id'=>$centre->id,'products'=>app(\App\Services\AssessmentCatalog::class)->products($centre->id)])->header('Cache-Control','no-store');}
    public function startFree(Request $r,Centre $centre,AssessmentPortalService $portal,\App\Services\AssessmentBundleService $bundles){
      $d=$r->validate(['wordpress_user_id'=>'required|string|max:120','first_name'=>'required|string|max:100','last_name'=>'required|string|max:100','phone'=>'required|string|max:20','email'=>'nullable|email|max:190','id'=>'required|uuid','kind'=>'required|in:test,bundle']);
       $eligible=collect(app(\App\Services\AssessmentCatalog::class)->products($centre->id))->firstWhere('id',$d['id']);abort_unless($eligible&&$eligible['kind']===$d['kind']&&$eligible['active']&&(int)$eligible['price']===0,422,'این مورد رایگان یا فعال نیست.');$client=$this->resolveOrCreatePortalClient($centre,$d,$this->managerActor($centre)->id);
      return DB::transaction(function()use($d,$centre,$portal,$bundles,$client){$model=$d['kind']==='test'?Assessment::class:\App\Models\AssessmentBundle::class;$item=$model::where('centre_id',$centre->id)->where('public_id',$d['id'])->lockForUpdate()->firstOrFail();abort_unless($item->sale_enabled&&(int)$item->sale_price===0,422,'این مورد رایگان یا فعال نیست؛ فهرست را تازه کنید.');$entry=collect(app(\App\Services\AssessmentCatalog::class)->products($centre->id))->firstWhere('id',$d['id']);abort_unless($entry&&$entry['active'],422,'آزمون هنوز منتشر نشده است.');$ref='free:'.$d['kind'].':'.$item->public_id.':'.$client->id;
      if($d['kind']==='bundle'){$e=$bundles->grant($item,$client,'wordpress-free',$ref,null);return response()->json(['enrollment'=>$bundles->payload($e),'message'=>'بسته رایگان فعال شد.']);}
      $a=$portal->grant($centre,$client,$item,$ref,null,['free'=>true],'wordpress-free');return response()->json(['assignment'=>$portal->assignmentPayload($a),'message'=>'آزمون رایگان فعال شد.']);
      });
    }
    public function grantBundle(Request $request,Centre $centre,\App\Services\AssessmentBundleService $service){
        $d=$request->validate(['wordpress_user_id'=>'required|string|max:120','first_name'=>'required|string|max:100','last_name'=>'required|string|max:100','phone'=>'required|string|max:20','email'=>'nullable|email|max:190','bundle_id'=>'required|uuid','order_id'=>'required|string|max:120','order_item_id'=>'required|string|max:120','expiry_days'=>'nullable|integer|between:1,3650']);
        $client=$this->resolveOrCreatePortalClient($centre,$d,$this->managerActor($centre)->id);$b=\App\Models\AssessmentBundle::where('centre_id',$centre->id)->where('public_id',$d['bundle_id'])->firstOrFail();$e=$service->grant($b,$client,'woocommerce','woocommerce:bundle:'.$d['order_id'].':'.$d['order_item_id'],$d['expiry_days']??null,['order_id'=>$d['order_id'],'order_item_id'=>$d['order_item_id']]);return response()->json(['message'=>'بسته آزمون فعال شد.','enrollment'=>$service->payload($e)],201);
    }
    public function claim(Request $r,Centre $centre){
        $d=$r->validate(['wordpress_user_id'=>'required|string|max:120','token'=>'required|regex:/^[a-f0-9]{64}$/']);
        DB::transaction(function()use($d,$centre){$claim=DB::table('assessment_portal_claims')->where('centre_id',$centre->id)->where('token_hash',hash('sha256',$d['token']))->lockForUpdate()->first();abort_unless($claim,404,'لینک اتصال معتبر نیست.');abort_if(\Illuminate\Support\Carbon::parse($claim->expires_at)->isPast(),410,'لینک اتصال منقضی شده؛ لینک جدید از مرکز بگیرید.');if($claim->wordpress_user_id)abort_unless($claim->wordpress_user_id===$d['wordpress_user_id'],409,'لینک را با همان حساب خریدار باز کنید.');if($claim->used_at){abort_unless($claim->wordpress_user_id===$d['wordpress_user_id'],409,'این لینک قبلاً برای حساب دیگری استفاده شده است.');return;}
            $client=Client::where('centre_id',$centre->id)->where('status','active')->whereNull('merged_into_id')->lockForUpdate()->findOrFail($claim->client_id);$existing=ExternalIdentity::where('provider','wordpress')->where('external_id',$d['wordpress_user_id'])->first();abort_if($existing&&(int)$existing->client_id!==(int)$client->id,409,'حساب شما به پرونده دیگری متصل است؛ با مرکز تماس بگیرید.');$linked=ExternalIdentity::where('provider','wordpress')->where('client_id',$client->id)->first();abort_if($linked&&$linked->external_id!==$d['wordpress_user_id'],409,'این پرونده به حساب دیگری متصل شده است.');ExternalIdentity::firstOrCreate(['provider'=>'wordpress','external_id'=>$d['wordpress_user_id']],['client_id'=>$client->id,'linked_at'=>now(),'last_synced_at'=>now()]);DB::table('assessment_portal_claims')->where('id',$claim->id)->update(['used_at'=>now(),'wordpress_user_id'=>$d['wordpress_user_id'],'updated_at'=>now()]);
        },3);return response()->json(['message'=>'پرونده به حساب شما متصل شد.']);
    }
    public function report(Request $r,Centre $centre,\App\Models\AssessmentDelivery $delivery){$d=$r->validate(['wordpress_user_id'=>'required|string|max:120']);$client=$this->portalClient($centre,$d['wordpress_user_id']);abort_unless($client&&(int)$delivery->centre_id===(int)$centre->id&&(int)$delivery->client_id===(int)$client->id&&$delivery->status==='ready',404);$document=$delivery->document;abort_unless($document,404);return response()->json(['report'=>['id'=>$delivery->public_id,'title'=>$document->title,'snapshot'=>$document->snapshot]])->header('Cache-Control','private, no-store');}

    public function createBookingIntent(Request $request, Centre $centre, CommerceBookingService $booking)
    {
        $data = $request->validate([
            'slot_id' => 'required|integer', 'wordpress_user_id' => 'required|string|max:120',
            'first_name' => 'required|string|max:100', 'last_name' => 'required|string|max:100',
            'phone' => 'required|string|max:20', 'email' => 'nullable|email|max:190', 'notes' => 'nullable|string|max:2000',
        ]);
        $actor = $this->managerActor($centre);
        $client = $this->resolveOrCreatePortalClient($centre, $data, $actor->id);
        $slot = AppointmentSlot::query()->where('centre_id', $centre->id)->findOrFail($data['slot_id']);
        $intent = $booking->create($centre, $client, $slot, $actor, $data['wordpress_user_id'], $data['notes'] ?? null);

        return response()->json(['booking' => $this->bookingPayload($intent)], 201);
    }

    public function telephoneHold(Request $request, Centre $centre, CommerceBookingService $booking,
        TelephoneBookingCatalogController $catalog)
    {
        $data = $request->validate([
            'branch_id' => 'required|integer|min:1', 'category_id' => 'required|integer|min:1',
            'topic_id' => 'required|integer|min:1', 'counselor_id' => 'required|integer|min:1',
            'slot_id' => 'required|integer|min:1', 'wordpress_user_id' => 'required|string|max:120',
            'first_name' => 'required|string|max:100', 'last_name' => 'required|string|max:100',
            'phone' => 'required|string|max:20', 'email' => 'nullable|email|max:190',
            'notes' => 'nullable|string|max:2000',
        ]);
        $branch = \App\Models\CentreBranch::where('centre_id', $centre->id)->where('is_active', true)
            ->findOrFail($data['branch_id']);
        $catalog->assertCatalogSlot($centre, $branch, (int) $data['topic_id'],
            (int) $data['counselor_id'], (int) $data['category_id']);
        $slot = AppointmentSlot::where('centre_id', $centre->id)->where('branch_id', $branch->id)
            ->where('topic_id', $data['topic_id'])->where('counselor_id', $data['counselor_id'])
            ->where('mode', 'phone')->where('status', 'available')->whereColumn('booked_count', '<', 'capacity')
            ->where('starts_at', '>', now())->findOrFail($data['slot_id']);
        $actor = $this->managerActor($centre);
        $client = $this->resolveOrCreatePortalClient($centre, $data, $actor->id);
        $intent = $booking->create($centre, $client, $slot, $actor, $data['wordpress_user_id'],
            $data['notes'] ?? null, true);
        return response()->json(['booking' => $this->bookingPayload($intent)], 201);
    }

    public function telephoneCancel(Request $request, Centre $centre, CommerceBookingIntent $intent,
        CommerceBookingService $booking)
    {
        $data = $request->validate(['wordpress_user_id'=>'required|string|max:120']);
        abort_unless((int)$intent->centre_id === (int)$centre->id &&
            hash_equals($intent->wordpress_user_id,$data['wordpress_user_id']) &&
            data_get($intent->metadata,'booking_channel') === 'telephone_stage01' && !data_get($intent->metadata,'native_site_id'),404);
        abort_if(\App\Models\TelephonePaymentAttempt::where('intent_id',$intent->id)->exists(),409,
            'پس از آغاز ارتباط بانکی، لغو خودکار مجاز نیست؛ ابتدا وضعیت وجه را بررسی کنید.');
        $cancelled = $booking->cancel($intent,$centre,$this->managerActor($centre),
            $data['wordpress_user_id'],'لغو نگهداری تلفنی پیش از اتصال بانکی');
        return response()->json(['booking'=>$this->bookingPayload($cancelled)]);
    }

    public function confirmBooking(Request $request, Centre $centre, CommerceBookingIntent $intent, CommerceBookingService $booking)
    {
        $data = $request->validate([
            'wordpress_user_id' => 'required|string|max:120', 'order_id' => 'required|string|max:120',
            'payment_method' => 'nullable|string|max:120', 'payment_reference' => 'nullable|string|max:190',
        ]);
        $intent = $booking->confirm($intent, $centre, $this->managerActor($centre), $data['wordpress_user_id'], $data['order_id'], array_filter([
            'payment_method' => $data['payment_method'] ?? null, 'payment_reference' => $data['payment_reference'] ?? null,
        ]));

        return response()->json(['message' => 'پرداخت و نوبت تأیید شد.', 'booking' => $this->bookingPayload($intent)]);
    }

    public function cancelBooking(Request $request, Centre $centre, CommerceBookingIntent $intent, CommerceBookingService $booking)
    {
        abort_if(data_get($intent->metadata,'native_site_id'),404);
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120', 'reason' => 'required|string|max:500']);
        $intent = $booking->cancel($intent, $centre, $this->managerActor($centre), $data['wordpress_user_id'], $data['reason']);

        return response()->json(['message' => 'رزرو پرداخت‌نشده آزاد شد.', 'booking' => $this->bookingPayload($intent)]);
    }

    public function grantAssessment(Request $request, Centre $centre, AssessmentPortalService $portal)
    {
        $data = $request->validate([
            'wordpress_user_id' => 'required|string|max:120', 'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100', 'phone' => 'required|string|max:20', 'email' => 'nullable|email|max:190',
            'assessment_id' => 'required|uuid', 'order_id' => 'required|string|max:120', 'order_item_id' => 'required|string|max:120',
            'product_id' => 'nullable|integer|min:1', 'product_name' => 'nullable|string|max:190',
            'expiry_days' => 'nullable|integer|min:1|max:3650',
        ]);
        $actor = $this->managerActor($centre);
        $client = $this->resolveOrCreatePortalClient($centre, $data, $actor->id);
        $assessment = Assessment::query()->where('centre_id', $centre->id)->where('public_id', $data['assessment_id'])->firstOrFail();
        $assignment = $portal->grant(
            $centre, $client, $assessment,
            'woocommerce:order:'.$data['order_id'].':item:'.$data['order_item_id'],
            isset($data['expiry_days']) ? (int) $data['expiry_days'] : null,
            array_filter(['order_id' => $data['order_id'], 'order_item_id' => $data['order_item_id'], 'product_id' => $data['product_id'] ?? null, 'product_name' => $data['product_name'] ?? null]),
        );

        return response()->json(['message' => 'دسترسی آزمون ثبت شد.', 'assignment' => $portal->assignmentPayload($assignment)], 201);
    }

    public function portalAssessments(Request $request, Centre $centre, AssessmentPortalService $portal)
    {
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120']);
        $client = $this->portalClient($centre, $data['wordpress_user_id']);
        if (! $client) {
            return response()->json(['data' => []]);
        }
        $assignments = AssessmentAssignment::query()->with(['assessment.currentVersion', 'version'])->where('centre_id', $centre->id)
            ->where('client_id', $client->id)->latest()->limit(100)->get();

        return response()->json(['data' => $assignments->map(fn ($assignment) => $portal->assignmentPayload($assignment))->values(),'bundles'=>\App\Models\AssessmentBundleEnrollment::where('centre_id',$centre->id)->where('client_id',$client->id)->latest()->limit(100)->get()->map(fn($e)=>app(\App\Services\AssessmentBundleService::class)->payload($e)),'reports'=>\App\Models\AssessmentDelivery::where('centre_id',$centre->id)->where('client_id',$client->id)->where('status','ready')->with('document')->latest()->get()->map(fn($d)=>['id'=>$d->public_id,'title'=>$d->document?->title])])->header('Cache-Control','private, no-store');
    }

    public function portalAssessment(Request $request, Centre $centre, AssessmentAssignment $assignment, AssessmentPortalService $portal)
    {
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120']);
        $this->assertAssignmentOwner($centre, $assignment, $data['wordpress_user_id']);

        return response()->json(['data' => $portal->assignmentPayload($assignment, true)]);
    }

    public function saveAssessment(Request $request, Centre $centre, AssessmentAssignment $assignment, AssessmentPortalService $portal)
    {
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120', 'answers' => 'present|array|max:500']);
        $this->assertAssignmentOwner($centre, $assignment, $data['wordpress_user_id']);
        $assignment = $portal->save($assignment, $data['answers']);

        return response()->json(['message' => 'پاسخ‌ها ذخیره شدند.', 'data' => $portal->assignmentPayload($assignment)]);
    }

    public function submitAssessment(Request $request, Centre $centre, AssessmentAssignment $assignment, AssessmentPortalService $portal)
    {
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120', 'answers' => 'present|array|max:500']);
        $this->assertAssignmentOwner($centre, $assignment, $data['wordpress_user_id']);
        $assignment = $portal->submit($assignment, $data['answers']);

        return response()->json(['message' => $assignment->version->form_settings['success_message']??'آزمون ثبت نهایی شد.', 'data' => $portal->assignmentPayload($assignment)]);
    }

    public function uploadAssessment(Request $request, Centre $centre, AssessmentAssignment $assignment, \App\Services\AssessmentUploadService $uploads)
    {
        $d=$request->validate(['wordpress_user_id'=>'required|string|max:120','question_id'=>'required|uuid','file_name'=>'required|string|max:200','file_base64'=>'required|string|max:14000000']);
        $this->assertAssignmentOwner($centre,$assignment,$d['wordpress_user_id']);$raw=base64_decode($d['file_base64'],true);abort_unless($raw!==false&&strlen($raw)<=10*1024*1024,422);
        $temp=tempnam(sys_get_temp_dir(),'ensha-assessment-');abort_unless($temp,500);try{file_put_contents($temp,$raw);$file=new \Illuminate\Http\UploadedFile($temp,basename($d['file_name']),null,null,true);$actor=(int)$this->portalClient($centre,$d['wordpress_user_id'])->user_id;$record=$uploads->store($assignment,$d['question_id'],$file,$actor);return response()->json(['id'=>(string)$record->id]);}finally{if(is_file($temp))unlink($temp);}
    }

    private function publicCounselors(Centre $centre): Builder
    {
        return User::query()->with('staffProfile')->where('status', 'active')->where('is_active', true)
            ->whereHas('staffProfile', fn (Builder $profile) => $profile->where('is_public', true))
            ->whereHas('roleAssignments', fn (Builder $assignment) => $assignment->where('centre_id', $centre->id)
                ->whereHas('role', fn (Builder $role) => $role->where('slug', 'counselor')))
            ->join('staff_profiles', 'staff_profiles.user_id', '=', 'users.id')->select('users.*')
            ->orderByDesc('staff_profiles.is_featured')->orderBy('staff_profiles.public_sort_order')->orderBy('users.last_name');
    }

    private function counselorPayload(User $user, bool $detail): array
    {
        $profile = $user->staffProfile;
        $topics = DB::table('counselor_topics as mapping')->join('service_topics as topic', 'topic.id', '=', 'mapping.topic_id')
            ->where('mapping.user_id', $user->id)->where('mapping.centre_id', request()->route('centre')->id)->where('mapping.is_active', true)
            ->where('topic.is_active', true)->orderBy('topic.name')->get(['topic.id', 'topic.name', 'topic.color']);
        $nextSlot = AppointmentSlot::query()->where('centre_id', request()->route('centre')->id)->where('counselor_id', $user->id)
            ->where('status', 'available')->where('starts_at', '>', now())->whereColumn('booked_count', '<', 'capacity')->orderBy('starts_at')->first();
        $payload = [
            'id' => $user->id, 'slug' => $profile->public_slug, 'name' => $user->display_name,
            'title' => $profile->public_title ?: $profile->job_title, 'specialty' => $profile->specialty,
            'short_bio' => $profile->short_bio, 'avatar_url' => $user->avatar_url,
            'featured' => (bool) $profile->is_featured, 'languages' => $profile->languages ?? [],
            'audiences' => $profile->audiences ?? [], 'session_modes' => $profile->session_modes ?? [],
            'topics' => $topics, 'next_available_at' => $nextSlot?->starts_at?->toIso8601String(),
        ];
        if ($detail) {
            $payload += [
                'biography' => $profile->biography, 'education' => $profile->education,
                'experience' => $profile->experience, 'therapeutic_approach' => $profile->therapeutic_approach,
                'license_number' => $profile->license_number, 'intro_video_url' => $profile->intro_video_url,
                'booking_notice' => $profile->booking_notice,
                'upcoming_slots' => AppointmentSlot::with('topic:id,name')->where('centre_id',request()->route('centre')->id)->where('counselor_id',$user->id)->where('status','available')->where('starts_at','>',now())->whereColumn('booked_count','<','capacity')->orderBy('starts_at')->limit(8)->get()->map(fn($slot)=>['id'=>$slot->id,'start'=>$slot->starts_at->toIso8601String(),'end'=>$slot->ends_at->toIso8601String(),'topic'=>$slot->topic?->name,'mode'=>$slot->mode]),
                'services' => DB::table('counselor_topics as mapping')->join('service_topics as topic','topic.id','=','mapping.topic_id')->where('mapping.user_id',$user->id)->where('mapping.centre_id',request()->route('centre')->id)->where('mapping.is_active',true)->where('topic.is_active',true)->get(['topic.name','topic.price','topic.session_minutes','mapping.price_override','mapping.duration_override'])->map(fn($row)=>['name'=>$row->name,'base_price'=>(int)($row->price_override??$row->price),'minutes'=>(int)($row->duration_override?:$row->session_minutes),'currency'=>'IRR']),
            ];
        }

        return $payload;
    }

    private function bookingPayload(CommerceBookingIntent $intent): array
    {
        $intent->loadMissing('appointment.topic', 'appointment.counselor');

        return [
            'id' => $intent->public_id, 'status' => $intent->status, 'amount' => (int) $intent->amount,
            'currency' => $intent->currency, 'expires_at' => $intent->expires_at->toIso8601String(),
            'appointment' => ['id' => $intent->appointment->public_id, 'number' => $intent->appointment->appointment_number,
                'start' => $intent->appointment->starts_at->toIso8601String(), 'end' => $intent->appointment->ends_at->toIso8601String(),
                'topic' => $intent->appointment->topic?->name, 'counselor' => $intent->appointment->counselor?->display_name],
        ];
    }

    private function assertAssignmentOwner(Centre $centre, AssessmentAssignment $assignment, string $wordpressUserId): void
    {
        $client = $this->portalClient($centre, $wordpressUserId);
        abort_unless($client && (int) $assignment->centre_id === (int) $centre->id && (int) $assignment->client_id === (int) $client->id, 404);
    }

    private function portalClient(Centre $centre, string $wordpressUserId): ?Client
    {
        return ExternalIdentity::query()->where('provider', 'wordpress')->where('external_id', $wordpressUserId)
            ->whereHas('client', fn ($query) => $query->where('centre_id', $centre->id)->whereNull('merged_into_id'))->with('client')->first()?->client;
    }

    private function resolveOrCreatePortalClient(Centre $centre, array $data, int $actorId): Client
    {
        $client = $this->portalClient($centre, $data['wordpress_user_id']);
        if ($client) {
            return $client;
        }
        $data['phone']=\App\Support\PhoneNormalizer::normalize($data['phone']);abort_unless(preg_match('/^\+?\d{7,15}$/',$data['phone']),422,'شماره تماس معتبر وارد کنید.');
        abort_if(ExternalIdentity::query()->where('provider', 'wordpress')->where('external_id', $data['wordpress_user_id'])->exists(), 409, 'این حساب WordPress قبلاً به مرکز دیگری متصل شده است.');

        if(User::where('phone',$data['phone'])->exists()){$existing=Client::where('centre_id',$centre->id)->where('status','active')->whereNull('merged_into_id')->whereHas('user',fn($q)=>$q->where('phone',$data['phone']))->first();if($existing)app(\App\Services\AssessmentDeliveryService::class)->requestAccountLink($existing,$data['wordpress_user_id']);abort(409,'این شماره در مرکز ثبت است. اگر پرونده متعلق به شماست، لینک اتصال پیامک‌شده را باز کنید؛ سپس خرید شما دوباره فعال‌سازی می‌شود.');}
        return DB::transaction(function () use ($centre, $data, $actorId) {
            $role = Role::query()->where('slug', 'client')->firstOrFail();
            $user = User::create(['first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'name' => trim($data['first_name'].' '.$data['last_name']),
                'phone' => $data['phone'], 'password' => Str::random(48), 'role' => 'client', 'role_id' => $role->id, 'centre_id' => $centre->id,
                'status' => 'active', 'is_active' => true, 'must_change_password' => true, 'created_by' => $actorId]);
            $user->roleAssignments()->create(['role_id' => $role->id, 'centre_id' => $centre->id]);
            $client = Client::create(['user_id' => $user->id, 'centre_id' => $centre->id, 'client_code' => 'WP-'.Str::upper(Str::random(10)), 'status' => 'active', 'profile_state' => 'minimal', 'created_by' => $actorId]);
            ExternalIdentity::create(['client_id' => $client->id, 'provider' => 'wordpress', 'external_id' => $data['wordpress_user_id'], 'external_email' => $data['email'] ?? null, 'linked_at' => now(), 'last_synced_at' => now()]);

            return $client;
        });
    }

    private function managerActor(Centre $centre): User
    {
        $id = DB::table('user_role_centres as urc')->join('roles as role', 'role.id', '=', 'urc.role_id')
            ->where('urc.centre_id', $centre->id)->whereIn('role.slug', ['manager', 'super_admin'])
            ->orderByRaw("CASE WHEN role.slug = 'manager' THEN 0 ELSE 1 END")->value('urc.user_id');
        abort_unless($id, 422, 'مدیر مرکز برای عملیات عمومی مشخص نشده است.');

        return User::findOrFail($id);
    }
}

