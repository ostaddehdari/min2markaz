<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\Client;
use App\Services\AppointmentBookingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    public function index(Request $request)
    {
        if (\App\Support\CounselorPrivacy::isCounselor($request->user())) return redirect()->route('counselor.calendar');
        abort_unless($request->user()->hasPermission('appointments.view'), 403);
        $appointments = Appointment::query()->visibleTo($request->user())
            ->with(['client.user', 'topic', 'counselor', 'slot.room'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('starts_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('starts_at', '<=', $request->date('to')))
            ->orderBy('starts_at')->paginate(30)->withQueryString();
        return view('appointments.index', compact('appointments'));
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->hasPermission('appointments.manage'), 403);
        $centreId = (int) $request->user()->centre_id;
        $slots = AppointmentSlot::with(['topic', 'counselor', 'room'])
            ->where('centre_id', $centreId)->where('status', 'available')->where('starts_at', '>', now())
            ->orderBy('starts_at')->limit(200)->get();
        $clients = Client::with('user')->where('centre_id', $centreId)->where('status', 'active')->orderBy('client_code')->get();
        return view('appointments.create', compact('slots', 'clients'));
    }

    public function store(Request $request, AppointmentBookingService $booking)
    {
        abort_unless($request->user()->hasPermission('appointments.manage'), 403);
        $data = $request->validate(['slot_id' => 'required|integer|exists:appointment_slots,id', 'client_id' => 'required|integer|exists:clients,id', 'case_id' => 'nullable|integer|exists:cases,id', 'notes' => 'nullable|string|max:2000', 'bride_client_id'=>'nullable|integer']);
        $slot = AppointmentSlot::findOrFail($data['slot_id']);
        $client = Client::findOrFail($data['client_id']);
        abort_unless($request->user()->isSuperAdmin() || ($slot->centre_id === $request->user()->centre_id && $client->centre_id === $request->user()->centre_id), 403);
        if (! empty($data['case_id'])) abort_unless($client->cases()->whereKey($data['case_id'])->exists(), 422, 'پرونده به مراجع انتخاب‌شده تعلق ندارد.');
        $marriage = trim((string) $slot->topic?->name) === 'مشاوره ازدواج';
        if ($marriage) {
            abort_unless(!empty($data['bride_client_id']) && (int)$data['bride_client_id'] !== (int)$data['client_id'] && Client::where('centre_id',$slot->centre_id)->whereKey($data['bride_client_id'])->exists(),422,'برای مشاوره ازدواج دو مراجعه‌کننده مستقل از همین مرکز الزامی هستند.');
        }
        $appointment = $booking->book((int) $data['slot_id'], (int) $data['client_id'], $data['case_id'] ?? null, $request->user()->id, $data['notes'] ?? null);
        if ($marriage) {
            \Illuminate\Support\Facades\DB::table('marriage_appointment_participants')->updateOrInsert(['appointment_id'=>$appointment->id],['centre_id'=>$slot->centre_id,'groom_client_id'=>$client->id,'bride_client_id'=>(int)$data['bride_client_id'],'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            app(\App\Services\AutomaticAssessmentBundleService::class)->run($appointment->id,(int)$data['bride_client_id']);
        }
        return redirect()->route('appointments.show', $appointment)->with('success', 'نوبت با قفل هم‌زمانی ثبت شد.');
    }

    public function show(Request $request, Appointment $appointment)
    {
        if (\App\Support\CounselorPrivacy::isCounselor($request->user())) return app(CounselorPortalController::class)->client($request,$appointment);
        abort_unless($request->user()->hasPermission('appointments.view'), 403);
        abort_unless(Appointment::visibleTo($request->user())->whereKey($appointment)->exists(), 403);
        $appointment->load(['client.user', 'case', 'topic', 'counselor', 'slot.room', 'tariff', 'histories.actor',
            'compensationSnapshot.rule',
            'paymentTransactions' => fn ($query) => $query->with(['receipt', 'creator', 'parent'])->orderByDesc('occurred_at')]);
        $statuses = \Illuminate\Support\Facades\DB::table('appointment_statuses')->where('centre_id',$appointment->centre_id)
            ->where('is_active',true)->orderBy('sort_order')->get();
        $openRegister = \App\Models\CashRegisterSession::where('cashier_id', $request->user()->id)->where('status', 'open')->first();
        $canManageTestLinks=($request->user()->hasPermission('tests.assign')||$request->user()->hasPermission('tests.manage'));
        $clientIds=[$appointment->client_id];
        $partner=\Illuminate\Support\Facades\DB::table('marriage_appointment_participants')->where('appointment_id',$appointment->id)->value('bride_client_id');
        if($partner)$clientIds[]=$partner;
        $appointmentTests=$canManageTestLinks?\App\Models\AssessmentAssignment::with(['assessment','client.user'])->where('centre_id',$appointment->centre_id)->whereIn('client_id',$clientIds)->latest()->limit(100)->get():collect();
        $appointmentBundles=$canManageTestLinks?\App\Models\AssessmentBundleEnrollment::with('assignments.assessment')->where('centre_id',$appointment->centre_id)->whereIn('client_id',$clientIds)->latest()->limit(30)->get():collect();
        $linkService=app(\App\Services\AssessmentPublicLinkService::class);
        $appointmentTestUrls=$canManageTestLinks?$appointmentTests->mapWithKeys(fn($a)=>[$a->public_id=>$linkService->url($a)]):collect();
        $appointmentSmsProviders=$canManageTestLinks?app(AssessmentLinkDeliveryController::class)->providerOptions($appointment->centre_id):[];
        return view('appointments.show', compact('appointment','statuses','openRegister','canManageTestLinks','appointmentTests','appointmentBundles','appointmentTestUrls','appointmentSmsProviders','linkService'));
    }

    public function transition(Request $request, Appointment $appointment, AppointmentBookingService $booking)
    {
        abort_unless($request->user()->hasPermission('appointments.status'), 403);
        abort_unless(Appointment::visibleTo($request->user())->whereKey($appointment)->exists(), 403);
        $data = $request->validate(['status' => 'required|string|max:24', 'reason' => 'nullable|string|max:1000']);
        abort_unless(in_array($data['status'],Appointment::STATUSES,true) || \Illuminate\Support\Facades\DB::table('appointment_statuses')
            ->where('centre_id',$appointment->centre_id)->where('slug',$data['status'])->where('is_active',true)->exists(),422);
        $booking->transition($appointment, $data['status'], $request->user()->id, $data['reason'] ?? null);
        return back()->with('success', 'وضعیت نوبت ثبت شد.');
    }
}
