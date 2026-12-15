<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\CashRegisterSession;
use App\Models\PaymentTransaction;
use App\Services\PaymentLedgerService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function allPayments(Request $request): View
    {
        abort_unless($request->user()->hasPermission('payments.view'), 403);
        $transactions = $this->paymentQuery($request)->paginate(50)->withQueryString();
        return view('finance.payments', compact('transactions'));
    }

    private function paymentQuery(Request $request)
    {
        abort_unless($request->user()->hasPermission('payments.view'),403);
        $centreId=$this->centreId($request);
        $f=$request->validate(['kind'=>'nullable|string|max:30','method'=>'nullable|string|max:30','q'=>'nullable|string|max:100','status'=>'nullable|string|max:30','client'=>'nullable|string|max:100','from'=>'nullable|date_format:Y-m-d','to'=>['nullable','date_format:Y-m-d', ...($request->filled('from')?['after_or_equal:from']:[])]]);
        return PaymentTransaction::with(['client.user','creator','receipt'])->where('centre_id',$centreId)
            ->when(!empty($f['kind']),fn($q)=>$q->where('kind',$f['kind']))
            ->when(!empty($f['method']),fn($q)=>$q->where('method',$f['method']))
            ->when(!empty($f['status']),fn($q)=>$q->where('status',$f['status']))
            ->when(!empty($f['from']),fn($q)=>$q->whereDate('occurred_at','>=',$f['from']))
            ->when(!empty($f['to']),fn($q)=>$q->whereDate('occurred_at','<=',$f['to']))
            ->when(!empty($f['q']),fn($q)=>$q->where(fn($inner)=>$inner->where('transaction_number','like','%'.$f['q'].'%')->orWhere('reference_number','like','%'.$f['q'].'%')))
            ->when(!empty($f['client']),fn($q)=>$q->whereHas('client.user',fn($user)=>$user->where(fn($names)=>$names->where('name','like','%'.$f['client'].'%')->orWhere('first_name','like','%'.$f['client'].'%')->orWhere('last_name','like','%'.$f['client'].'%'))))
            ->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function exportPayments(Request $request)
    {
        $query=$this->paymentQuery($request);
        return response()->streamDownload(function()use($query){
            $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
            fputcsv($out,['شماره','مراجع','تاریخ','نوع','روش','مبلغ','واحد','وضعیت','مرجع']);
            foreach($query->lazy(100) as $row){
                $cells=[$row->transaction_number,$row->client?->user?->display_name,$row->occurred_at?->format('Y-m-d H:i'),$row->kind,$row->method,$row->signed_amount,$row->currency,$row->status,$row->reference_number];
                fputcsv($out,array_map(fn($cell)=>preg_match('/^[\s]*[=+@-]/u',(string)$cell)?"'".$cell:(string)$cell,$cells));
            }fclose($out);
        },'ensha-payments-'.now()->format('Y-m-d').'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }

    public function index(Request $request, PaymentLedgerService $ledger): View
    {
        abort_unless($request->user()->hasPermission('payments.view'), 403);
        $centreId = $this->centreId($request);
        $openSession = CashRegisterSession::with('cashier')->where('centre_id', $centreId)
            ->where('cashier_id', $request->user()->id)->where('status', 'open')->first();
        $registerTotals = $openSession ? $ledger->registerTotals($openSession) : null;
        $appointments = Appointment::with(['client.user', 'topic', 'counselor'])
            ->where('centre_id', $centreId)->where('balance_amount', '>', 0)
            ->whereNotIn('status', ['cancelled'])->orderByDesc('starts_at')->limit(40)->get();
        $transactions = PaymentTransaction::with(['receipt', 'appointment.client.user', 'creator', 'parent'])
            ->where('centre_id', $centreId)->orderByDesc('occurred_at')->limit(60)->get();
        $recentSessions = CashRegisterSession::with(['cashier', 'closedBy'])->where('centre_id', $centreId)
            ->orderByDesc('opened_at')->limit(15)->get();
        $summary = [
            'today_net' => (int) PaymentTransaction::where('centre_id', $centreId)->whereDate('occurred_at', today())->sum('signed_amount'),
            'today_cash' => (int) PaymentTransaction::where('centre_id', $centreId)->whereDate('occurred_at', today())->where('method', 'cash')->sum('signed_amount'),
            'outstanding' => (int) Appointment::where('centre_id', $centreId)->whereNotIn('status', ['cancelled'])->sum('balance_amount'),
            'open_registers' => CashRegisterSession::where('centre_id', $centreId)->where('status', 'open')->count(),
        ];
        return view('finance.cashier', compact('openSession', 'registerTotals', 'appointments', 'transactions', 'recentSessions', 'summary'));
    }

    public function openRegister(Request $request, PaymentLedgerService $ledger): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()->hasPermission('cash_register.manage'), 403);
        $this->centreId($request);
        $data = $request->validate(['opening_cash_amount' => 'required|integer|min:0|max:999999999999', 'opening_note' => 'nullable|string|max:1000']);
        $session = $ledger->openRegister($request->user(), (int) $data['opening_cash_amount'], $data['opening_note'] ?? null);
        Audit::record('بازکردن صندوق روزانه', $request, 'warning', ['session' => $session->session_number, 'opening' => $session->opening_cash_amount], $session, 'cash_register.opened');
        if($request->expectsJson())return response()->json(['message'=>'صندوق روزانه باز شد.','register'=>['id'=>$session->public_id,'number'=>$session->session_number]]);
        return back()->with('success', 'صندوق روزانه باز شد.');
    }

    public function closeRegister(Request $request, CashRegisterSession $session, PaymentLedgerService $ledger): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('cash_register.manage'), 403);
        $data = $request->validate(['counted_cash_amount' => 'required|integer|min:0|max:999999999999', 'closing_note' => 'nullable|string|max:1000']);
        $closed = $ledger->closeRegister($session, $request->user(), (int) $data['counted_cash_amount'], $data['closing_note'] ?? null);
        Audit::record('بستن و تطبیق صندوق روزانه', $request, 'warning', ['session' => $closed->session_number, 'difference' => $closed->difference_amount], $closed, 'cash_register.closed');
        return back()->with('success', 'صندوق بسته و اختلاف آن ثبت شد.');
    }

    public function payment(Request $request, Appointment $appointment, PaymentLedgerService $ledger): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()->hasPermission('payments.create'), 403);
        $data = $request->validate([
            'amount' => 'required|integer|min:1|max:999999999999',
            'method' => ['required', Rule::in(PaymentLedgerService::METHODS)],
            'reference_number' => 'nullable|string|max:100', 'note' => 'nullable|string|max:1000',
            'idempotency_key' => 'nullable|uuid',
        ]);
        $transaction = $ledger->postPayment($appointment, $request->user(), (int) $data['amount'], $data['method'], $data['reference_number'] ?? null, $data['note'] ?? null, $data['idempotency_key'] ?? null);
        Audit::record('ثبت دریافت نوبت', $request, 'warning', ['transaction' => $transaction->transaction_number, 'amount' => $transaction->amount, 'method' => $transaction->method], $transaction, 'payment.posted');
        if($request->expectsJson())return response()->json(['message'=>'دریافت ثبت و رسید صادر شد.','payment'=>['id'=>$transaction->public_id,'number'=>$transaction->transaction_number,'amount'=>(int)$transaction->amount,'receipt'=>['number'=>$transaction->receipt->receipt_number,'snapshot'=>$transaction->receipt->snapshot]],'balance'=>(int)$transaction->appointment->balance_amount]);
        return redirect()->route('finance.receipts.show', $transaction->receipt)->with('success', 'دریافت ثبت و رسید صادر شد.');
    }

    public function refund(Request $request, PaymentTransaction $transaction, PaymentLedgerService $ledger): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('payments.refund'), 403);
        $data = $request->validate(['amount' => 'required|integer|min:1|max:999999999999', 'note' => 'required|string|max:1000']);
        $refund = $ledger->refund($transaction, $request->user(), (int) $data['amount'], $data['note']);
        Audit::record('ثبت برگشت وجه', $request, 'warning', ['transaction' => $refund->transaction_number, 'parent' => $transaction->transaction_number, 'amount' => $refund->amount], $refund, 'payment.refunded');
        return redirect()->route('finance.receipts.show', $refund->receipt)->with('success', 'برگشت وجه ثبت و رسید صادر شد.');
    }

    public function void(Request $request, PaymentTransaction $transaction, PaymentLedgerService $ledger): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('payments.void'), 403);
        $data = $request->validate(['reason' => 'required|string|min:5|max:1000']);
        $void = $ledger->void($transaction, $request->user(), $data['reason']);
        Audit::record('ابطال تراکنش مالی', $request, 'warning', ['transaction' => $void->transaction_number, 'parent' => $transaction->transaction_number, 'amount' => $void->amount], $void, 'payment.voided');
        return redirect()->route('finance.receipts.show', $void->receipt)->with('success', 'سند ابطال ثبت و رسید صادر شد.');
    }

    private function centreId(Request $request): int
    {
        abort_if(! $request->user()->centre_id, 422, 'زمینه مرکز برای کاربر فعال نیست.');
        return (int) $request->user()->centre_id;
    }
}
