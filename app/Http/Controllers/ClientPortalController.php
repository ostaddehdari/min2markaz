<?php
namespace App\Http\Controllers;
use App\Models\{Client,Appointment,AssessmentAssignment,PaymentTransaction,DirectPaymentLink};
use Illuminate\Http\Request;
class ClientPortalController extends Controller {
 public function home(Request $r){
    $ids=Client::where('centre_id',$r->user()->centre_id)->where('user_id',$r->user()->id)->pluck('id');
    $appointments=Appointment::with('counselor','topic')->whereIn('client_id',$ids)->orderByDesc('starts_at')->paginate(15,['*'],'appointments_page');
    $payments=PaymentTransaction::whereIn('client_id',$ids)->where('status','posted')->latest('occurred_at')->paginate(15,['*'],'payments_page');
    $metrics=['upcoming'=>Appointment::whereIn('client_id',$ids)->where('starts_at','>',now())->whereNotIn('status',['cancelled','completed','no_show'])->count(),'tests'=>AssessmentAssignment::whereIn('client_id',$ids)->whereIn('status',['not_started','in_progress'])->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->count(),'completed'=>Appointment::whereIn('client_id',$ids)->where('status','completed')->count(),'payments'=>PaymentTransaction::whereIn('client_id',$ids)->where('status','posted')->where('kind','payment')->count()];
    $links=DirectPaymentLink::whereIn('appointment_id',$appointments->pluck('id'))->whereIn('status',['created','pending'])->where('expires_at','>',now())->latest()->get()->unique('appointment_id')->keyBy('appointment_id');
    return view('client-portal.home',compact('appointments','payments','metrics','links'));
 }
 public function receipt(Request $r,PaymentTransaction $payment){
    abort_unless(Client::whereKey($payment->client_id)->where('centre_id',$r->user()->centre_id)->where('user_id',$r->user()->id)->exists()&&$payment->status==='posted',403);$payment->load('receipt','appointment');return view('client-portal.receipt',compact('payment'));
 }
}
