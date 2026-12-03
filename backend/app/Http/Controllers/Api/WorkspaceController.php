<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TantiemesAllocator;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkspaceController extends Controller
{
    public function dashboard(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'accountant'], true), 403);
        $tenant = (int) $request->user()->tenant_id;
        $rows = DB::table('charge_call_items as i')->join('lots as l', 'l.id', '=', 'i.lot_id')->join('residences as r', 'r.id', '=', 'l.residence_id')->join('lot_owner as lo', function ($j) {
            $j->on('lo.lot_id', '=', 'l.id')->where('lo.is_primary', true);
        })->join('owners as o', 'o.id', '=', 'lo.owner_id')->join('charge_calls as c', 'c.id', '=', 'i.charge_call_id')->where('i.tenant_id', $tenant)->where('l.tenant_id', $tenant)->where('r.tenant_id', $tenant)->where('lo.tenant_id', $tenant)->where('o.tenant_id', $tenant)->where('c.tenant_id', $tenant)->whereColumn('i.amount_centimes', '>', 'i.paid_centimes')->select('i.id as item_id', 'i.amount_centimes', 'i.paid_centimes', 'i.tantiemes_snapshot', 'l.id as lot_id', 'l.reference as lot', 'r.name as residence', 'r.city', 'o.id as owner_id', 'o.full_name as owner', 'o.email', 'o.phone', 'c.reference as call_reference', 'c.period', 'c.due_date')->orderBy('c.due_date')->get()->map(function ($x) {
            $x->due_centimes = (int) $x->amount_centimes - (int) $x->paid_centimes;
            $x->status = now()->toDateString() > $x->due_date ? 'En retard' : 'À régler';

            return $x;
        });

        return response()->json([
            'stats' => ['unpaid_centimes' => (int) $rows->sum('due_centimes'), 'lots_with_balance' => $rows->unique('lot_id')->count(), 'receipts_centimes' => (int) DB::table('payments')->where('tenant_id', $tenant)->sum('amount_centimes'), 'recovery_rate' => null],
            'items' => $rows, 'residences' => DB::table('residences')->where('tenant_id', $tenant)->orderBy('name')->get(),
        ]);
    }

    public function generateCall(Request $request, TantiemesAllocator $allocator)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'accountant'], true), 403);
        $data = $request->validate(['residence_id' => ['required', 'integer'], 'period' => ['required', 'string', 'max:30'], 'due_date' => ['required', 'date'], 'total_amount_centimes' => ['required', 'integer', 'min:1']]);
        $tenant = (int) $request->user()->tenant_id;
        $residence = DB::table('residences')->where('tenant_id', $tenant)->where('id', $data['residence_id'])->first();
        abort_if($residence === null, 404);
        $lots = DB::table('lots')->where('tenant_id', $tenant)->where('residence_id', $residence->id)->orderBy('id')->get();
        if ($lots->isEmpty()) {
            throw ValidationException::withMessages(['residence_id' => ['Cette résidence ne contient aucun lot.']]);
        }
        if ((int) $lots->sum('tantiemes') !== (int) $residence->total_tantiemes) {
            throw ValidationException::withMessages(['residence_id' => ['La somme des tantièmes des lots doit correspondre au total de la résidence.']]);
        }
        $allocations = $allocator->allocate((int) $data['total_amount_centimes'], $lots->mapWithKeys(fn ($l) => [$l->id => (int) $l->tantiemes])->all());
        $call = DB::transaction(function () use ($tenant, $residence, $data, $lots, $allocations, $request) {
            $reference = 'SF-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
            $id = DB::table('charge_calls')->insertGetId(['tenant_id' => $tenant, 'residence_id' => $residence->id, 'reference' => $reference, 'period' => $data['period'], 'due_date' => $data['due_date'], 'total_amount_centimes' => $data['total_amount_centimes'], 'status' => 'issued', 'issued_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($lots as $lot) {
                DB::table('charge_call_items')->insert(['tenant_id' => $tenant, 'charge_call_id' => $id, 'lot_id' => $lot->id, 'tantiemes_snapshot' => $lot->tantiemes, 'amount_centimes' => $allocations[$lot->id], 'paid_centimes' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('notifications')->insert(['tenant_id' => $tenant, 'user_id' => $request->user()->id, 'type' => 'charge_call', 'title' => 'Appel de fonds généré', 'message' => $reference.' · '.$data['period'], 'data' => json_encode(['charge_call_id' => $id]), 'created_at' => now(), 'updated_at' => now()]);

            return DB::table('charge_calls')->where('id', $id)->first();
        });

        return response()->json(['charge_call' => $call, 'allocations' => $allocations], 201);
    }

    public function recordPayment(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'accountant'], true), 403);
        $data = $request->validate(['charge_call_item_id' => ['required', 'integer'], 'amount_centimes' => ['required', 'integer', 'min:1'], 'method' => ['required', 'in:bank_transfer,cash,cheque'], 'paid_at' => ['required', 'date'], 'payer_type' => ['nullable', 'in:owner,renter'], 'paid_by_name' => ['nullable', 'string', 'max:255'], 'paid_by_phone' => ['nullable', 'string', 'max:40'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $tenant = (int) $request->user()->tenant_id;
        $result = DB::transaction(function () use ($tenant, $data, $request) {
            $item = DB::table('charge_call_items')->where('tenant_id', $tenant)->where('id', $data['charge_call_item_id'])->lockForUpdate()->first();
            abort_if($item === null, 404);
            $outstanding = (int) $item->amount_centimes - (int) $item->paid_centimes;
            if ($data['amount_centimes'] > $outstanding) {
                throw ValidationException::withMessages(['amount_centimes' => ['Le paiement dépasse le solde restant.']]);
            }
            $lot = DB::table('lots')->where('tenant_id', $tenant)->where('id', $item->lot_id)->first();
            $chargeCall = DB::table('charge_calls')->where('tenant_id', $tenant)->where('id', $item->charge_call_id)->first();
            abort_unless($lot && $chargeCall, 404);
            $owner = DB::table('lot_owner')->where('tenant_id', $tenant)->where('lot_id', $item->lot_id)->where('is_primary', true)->first();
            abort_unless($owner && DB::table('owners')->where('tenant_id', $tenant)->where('id', $owner->owner_id)->exists(), 422);
            $payerType = $data['payer_type'] ?? ($lot->payer_type ?? 'owner');
            $payerName = $data['paid_by_name'] ?? ($payerType === 'renter' ? ($lot->renter_name ?? null) : DB::table('owners')->where('tenant_id', $tenant)->where('id', $owner->owner_id)->value('full_name'));
            $payerPhone = $data['paid_by_phone'] ?? ($payerType === 'renter' ? ($lot->renter_phone ?? null) : DB::table('owners')->where('tenant_id', $tenant)->where('id', $owner->owner_id)->value('phone'));
            $ref = 'PAY-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
            $paymentId = DB::table('payments')->insertGetId(['tenant_id' => $tenant, 'owner_id' => $owner->owner_id, 'reference' => $ref, 'paid_at' => $data['paid_at'], 'amount_centimes' => $data['amount_centimes'], 'method' => $data['method'], 'payer_type' => $payerType, 'paid_by_name' => $payerName, 'paid_by_phone' => $payerPhone, 'status' => 'recorded', 'notes' => $data['notes'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('payment_allocations')->insert(['tenant_id' => $tenant, 'payment_id' => $paymentId, 'charge_call_item_id' => $item->id, 'amount_centimes' => $data['amount_centimes'], 'created_at' => now(), 'updated_at' => now()]);
            DB::table('charge_call_items')->where('id', $item->id)->update(['paid_centimes' => (int) $item->paid_centimes + (int) $data['amount_centimes'], 'updated_at' => now()]);
            DB::table('notifications')->insert(['tenant_id' => $tenant, 'user_id' => $request->user()->id, 'type' => 'payment', 'title' => 'Nouveau paiement enregistré', 'message' => $ref.' · '.number_format($data['amount_centimes'] / 100, 2, ',', ' ').' MAD', 'data' => json_encode(['payment_id' => $paymentId]), 'created_at' => now(), 'updated_at' => now()]);

            return DB::table('payments')->where('id', $paymentId)->first();
        });
        $payerContact = DB::table('charge_call_items as i')->join('lots as l', 'l.id', '=', 'i.lot_id')->where('i.tenant_id', $request->user()->tenant_id)->where('i.id', $data['charge_call_item_id'])->select('l.payer_type', 'l.renter_email')->first();
        $recipient = ($payerContact?->payer_type === 'renter') ? ($payerContact->renter_email ?? null) : DB::table('owners')->where('tenant_id', $request->user()->tenant_id)->where('id', $result->owner_id)->value('email');
        if ($recipient) {
            try {
                Mail::raw('Bonjour, votre paiement '.$result->reference.' de '.number_format($result->amount_centimes / 100, 2, ',', ' ').' MAD a été enregistré. Votre reçu est disponible ici : '.url('/api/v1/payments/'.$result->id.'/receipt'), fn ($message) => $message->to($recipient)->subject('Votre reçu de paiement SyndicFlow'));
            } catch (\Throwable $exception) {
                Log::warning('Payment receipt email failed; payment remains recorded.', ['payment_id' => $result->id, 'error' => $exception->getMessage()]);
            }
        }

        return response()->json(['payment' => $result, 'receipt_url' => url('/api/v1/payments/'.$result->id.'/receipt')], 201);
    }

    public function notifications(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'accountant'], true), 403);
        $tenant = (int) $request->user()->tenant_id;
        $items = DB::table('notifications')->where('tenant_id', $tenant)->where(function ($q) use ($request) {
            $q->whereNull('user_id')->orWhere('user_id', $request->user()->id);
        })->latest()->limit(30)->get();

        return response()->json(['items' => $items, 'unread_count' => $items->whereNull('read_at')->count()]);
    }

    public function markNotificationsRead(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'accountant'], true), 403);
        DB::table('notifications')->where('tenant_id', $request->user()->tenant_id)->where(function ($q) use ($request) {
            $q->whereNull('user_id')->orWhere('user_id', $request->user()->id);
        })->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['message' => 'Notifications marquées comme lues.']);
    }

    public function remind(Request $request)
    {
        $data = $request->validate(['owner_id' => ['required', 'integer'], 'charge_call_item_id' => ['required', 'integer'], 'channel' => ['required', 'in:whatsapp,email']]);
        $tenant = (int) $request->user()->tenant_id;
        $owner = DB::table('owners')->where('tenant_id', $tenant)->where('id', $data['owner_id'])->first();
        abort_if($owner === null, 404);
        $item = DB::table('charge_call_items as i')->join('lots as l', 'l.id', '=', 'i.lot_id')->join('charge_calls as c', 'c.id', '=', 'i.charge_call_id')->where('i.tenant_id', $tenant)->where('l.tenant_id', $tenant)->where('c.tenant_id', $tenant)->where('i.id', $data['charge_call_item_id'])->select('i.*', 'l.reference', 'l.payer_type', 'l.renter_name', 'l.renter_phone', 'l.renter_email', 'c.period')->first();
        abort_if($item === null, 404);
        $balance = (int) $item->amount_centimes - (int) $item->paid_centimes;
        $payerIsRenter = ($item->payer_type ?? 'owner') === 'renter';
        $payerName = $payerIsRenter ? ($item->renter_name ?: $owner->full_name) : $owner->full_name;
        $payerPhone = $payerIsRenter ? $item->renter_phone : $owner->phone;
        $payerEmail = $payerIsRenter ? $item->renter_email : $owner->email;
        $message = 'Bonjour '.$payerName.", nous vous rappelons qu'un solde de ".number_format($balance / 100, 2, ',', ' ').' MAD reste dû pour le lot '.$item->reference.' ('.$item->period.'). Merci de régulariser votre situation ou de contacter votre syndic. Choukrane.';
        DB::table('reminder_logs')->insert(['tenant_id' => $tenant, 'owner_id' => $owner->id, 'charge_call_item_id' => $item->id, 'channel' => $data['channel'], 'message' => $message, 'status' => 'prepared', 'created_at' => now(), 'updated_at' => now()]);
        $phone = preg_replace('/\D+/', '', $payerPhone ?? '');
        if (str_starts_with($phone, '0')) {
            $phone = '212'.substr($phone, 1);
        }
        if ($data['channel'] === 'email' && $payerEmail) {
            try {
                Mail::raw($message, fn ($mail) => $mail->to($payerEmail, $payerName)->subject('Rappel de charges - '.$item->reference));
            } catch (\Throwable $exception) {
                Log::warning('Reminder email failed; reminder was logged.', ['owner_id' => $owner->id, 'error' => $exception->getMessage()]);
            }
        }

        return response()->json(['message' => $message, 'whatsapp_url' => $data['channel'] === 'whatsapp' && $phone ? 'https://wa.me/'.$phone.'?text='.urlencode($message) : null, 'mailto_url' => $data['channel'] === 'email' && $payerEmail ? 'mailto:'.$payerEmail.'?subject='.urlencode('Rappel de charges - '.$item->reference).'&body='.urlencode($message) : null]);
    }

    public function import(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'accountant'], true), 403);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $tenant = (int) $request->user()->tenant_id;
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        if (! $handle) {
            throw ValidationException::withMessages(['file' => ['Impossible de lire le fichier.']]);
        }
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', fgets($handle));
        $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',');
        $headers = str_getcsv(trim($firstLine), $delimiter);
        $headers = array_map(fn ($v) => Str::snake(trim((string) $v)), $headers);
        $required = ['residence', 'city', 'lot_reference', 'tantiemes', 'owner_name'];
        if (array_diff($required, $headers)) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => ['Colonnes requises : residence, city, lot_reference, tantiemes, owner_name, email, phone.']]);
        }
        $count = 0;
        DB::transaction(function () use ($handle, $headers, $tenant, &$count, $delimiter) {
            $residenceIds = [];
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                if (count($row) !== count($headers)) {
                    continue;
                } $d = array_combine($headers, array_map('trim', $row));
                $t = (int) ($d['tantiemes'] ?? 0);
                if ($t < 1) {
                    continue;
                }
                $resId = DB::table('residences')->where(['tenant_id' => $tenant, 'name' => $d['residence']])->value('id');
                $resId = $resId ?: DB::table('residences')->insertGetId(['tenant_id' => $tenant, 'name' => $d['residence'], 'city' => $d['city'], 'total_tantiemes' => 0, 'created_at' => now(), 'updated_at' => now()]);
                $residenceIds[] = (int) $resId;
                $email = trim((string) ($d['email'] ?? ''));
                $ownerId = $email !== '' ? DB::table('owners')->where(['tenant_id' => $tenant, 'email' => $email])->value('id') : null;
                $ownerId = $ownerId ?: DB::table('owners')->insertGetId(['tenant_id' => $tenant, 'full_name' => $d['owner_name'], 'email' => $email ?: null, 'phone' => $d['phone'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
                $lotId = DB::table('lots')->where(['tenant_id' => $tenant, 'residence_id' => $resId, 'reference' => $d['lot_reference']])->value('id');
                if (! $lotId) {
                    DB::table('lots')->insert(['tenant_id' => $tenant, 'residence_id' => $resId, 'reference' => $d['lot_reference'], 'tantiemes' => $t, 'created_at' => now(), 'updated_at' => now()]);
                } else {
                    DB::table('lots')->where('id', $lotId)->update(['tantiemes' => $t, 'updated_at' => now()]);
                }
                $lotId = DB::table('lots')->where(['tenant_id' => $tenant, 'residence_id' => $resId, 'reference' => $d['lot_reference']])->value('id');
                DB::table('lot_owner')->updateOrInsert(['tenant_id' => $tenant, 'lot_id' => $lotId, 'owner_id' => $ownerId], ['is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
                $count++;
            }
            foreach (array_unique($residenceIds) as $residenceId) {
                $total = (int) DB::table('lots')->where('tenant_id', $tenant)->where('residence_id', $residenceId)->sum('tantiemes');
                DB::table('residences')->where('tenant_id', $tenant)->where('id', $residenceId)->update(['total_tantiemes' => $total, 'updated_at' => now()]);
            }
        });
        fclose($handle);

        return response()->json(['imported_rows' => $count], 201);
    }

    public function receipt(Request $request, int $id)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'accountant'], true), 403);
        $payment = DB::table('payments as p')->join('owners as o', 'o.id', '=', 'p.owner_id')->where('p.tenant_id', $request->user()->tenant_id)->where('o.tenant_id', $request->user()->tenant_id)->where('p.id', $id)->select('p.*', 'o.full_name')->first();
        abort_if($payment === null, 404);
        $alloc = DB::table('payment_allocations as a')->join('charge_call_items as i', 'i.id', '=', 'a.charge_call_item_id')->join('lots as l', 'l.id', '=', 'i.lot_id')->join('charge_calls as c', 'c.id', '=', 'i.charge_call_id')->where('a.tenant_id', $request->user()->tenant_id)->where('i.tenant_id', $request->user()->tenant_id)->where('l.tenant_id', $request->user()->tenant_id)->where('c.tenant_id', $request->user()->tenant_id)->where('a.payment_id', $id)->select('l.reference', 'c.period')->first();
        $html = view('receipt', compact('payment', 'alloc'))->render();
        if (class_exists(Dompdf::class)) {
            $pdf = new Dompdf;
            $pdf->loadHtml($html, 'UTF-8');
            $pdf->setPaper('A4');
            $pdf->render();

            return response($pdf->output())->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'inline; filename='.$payment->reference.'.pdf');
        }

        return response($html)->header('Content-Type', 'text/html; charset=utf-8');
    }
}
