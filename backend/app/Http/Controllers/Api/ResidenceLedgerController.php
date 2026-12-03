<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResidenceLedgerController extends Controller
{
    public function show(Request $request, int $residence)
    {
        $user = $request->user();
        $query = DB::table('residences')->where('id', $residence);
        if (! $user->is_super_admin) {
            abort_unless(in_array($user->role, ['admin', 'accountant'], true), 403);
            abort_unless(DB::table('tenants')->where('id', $user->tenant_id)->whereIn('subscription_status', ['trial', 'active'])->exists(), 403, 'Abonnement suspendu.');
            $query->where('tenant_id', $user->tenant_id);
        }
        $res = $query->first();
        abort_if($res === null, 404);
        $tenantId = (int) $res->tenant_id;

        $lots = DB::table('lots as l')
            ->leftJoin('lot_owner as lo', function ($join) use ($tenantId) {
                $join->on('lo.lot_id', '=', 'l.id')->where('lo.tenant_id', $tenantId)->where('lo.is_primary', true);
            })
            ->leftJoin('owners as o', function ($join) use ($tenantId) {
                $join->on('o.id', '=', 'lo.owner_id')->where('o.tenant_id', $tenantId);
            })
            ->where('l.tenant_id', $tenantId)->where('l.residence_id', $res->id)
            ->select('l.id as lot_id', 'l.reference', 'l.occupancy_status', 'l.renter_name', 'l.renter_phone',
                'l.renter_email', 'l.payer_type', 'o.id as owner_id', 'o.full_name as owner_name',
                'o.phone as owner_phone', 'o.email as owner_email')
            ->orderBy('l.reference')->get();

        $items = DB::table('charge_call_items as i')
            ->join('lots as l', 'l.id', '=', 'i.lot_id')
            ->join('charge_calls as c', 'c.id', '=', 'i.charge_call_id')
            ->where('i.tenant_id', $tenantId)->where('l.tenant_id', $tenantId)
            ->where('c.tenant_id', $tenantId)->where('l.residence_id', $res->id)
            ->select('i.id as item_id', 'i.lot_id', 'i.amount_centimes', 'i.paid_centimes', 'c.due_date', 'c.period', 'c.reference as call_reference')
            ->orderByDesc('c.due_date')->get()->groupBy('lot_id');

        $paymentRows = DB::table('payment_allocations as a')
            ->join('payments as p', 'p.id', '=', 'a.payment_id')
            ->join('charge_call_items as i', 'i.id', '=', 'a.charge_call_item_id')
            ->join('lots as l', 'l.id', '=', 'i.lot_id')
            ->where('a.tenant_id', $tenantId)->where('p.tenant_id', $tenantId)
            ->where('i.tenant_id', $tenantId)->where('l.tenant_id', $tenantId)
            ->where('l.residence_id', $res->id)
            ->select('l.id as lot_id', 'p.id as payment_id', 'p.reference as receipt_number',
                'p.paid_at', 'p.method', 'p.payer_type', 'p.paid_by_name', 'p.paid_by_phone',
                'p.amount_centimes', 'a.amount_centimes as allocated_centimes')
            ->orderByDesc('p.paid_at')->get()->groupBy('lot_id');

        $rows = $lots->map(function ($lot) use ($items, $paymentRows) {
            $lotItems = $items->get($lot->lot_id, collect());
            $due = (int) $lotItems->sum('amount_centimes');
            $paid = (int) $lotItems->sum('paid_centimes');
            $latestItem = $lotItems->sortByDesc('due_date')->first();
            $payableItem = $lotItems->filter(fn ($item) => (int) $item->amount_centimes > (int) $item->paid_centimes)->sortByDesc('due_date')->first();
            $payments = $paymentRows->get($lot->lot_id, collect())->values();
            $latestPayment = $payments->first();
            $status = $due <= 0 || $paid <= 0 ? 'unpaid' : ($paid >= $due ? 'paid' : 'partial');
            $lot->due_centimes = max(0, $due - $paid);
            $lot->amount_due_centimes = $due;
            $lot->amount_paid_centimes = $paid;
            $lot->charge_call_item_id = $payableItem?->item_id;
            $lot->payable_centimes = $payableItem ? max(0, (int) $payableItem->amount_centimes - (int) $payableItem->paid_centimes) : 0;
            $lot->due_date = $latestItem?->due_date;
            $lot->period = $latestItem?->period;
            $lot->status = $status;
            $lot->paid_at = $latestPayment?->paid_at;
            $lot->method = $latestPayment?->method;
            $lot->receipt_number = $latestPayment?->receipt_number;
            $lot->payer_name = $latestPayment?->paid_by_name ?: ($lot->payer_type === 'renter' ? $lot->renter_name : $lot->owner_name);
            $lot->payer_phone = $latestPayment?->paid_by_phone ?: ($lot->payer_type === 'renter' ? $lot->renter_phone : $lot->owner_phone);
            $lot->payments = $payments->map(fn ($p) => [
                'id' => $p->payment_id, 'receipt_number' => $p->receipt_number, 'paid_at' => $p->paid_at,
                'method' => $p->method, 'payer_type' => $p->payer_type, 'paid_by_name' => $p->paid_by_name,
                'paid_by_phone' => $p->paid_by_phone, 'amount_centimes' => (int) $p->allocated_centimes,
            ])->all();

            return $lot;
        });

        $allItems = $items->flatten(1);

        return response()->json([
            'residence' => ['id' => $res->id, 'name' => $res->name, 'city' => $res->city],
            'stats' => [
                'total_lots' => $rows->count(),
                'rented' => $rows->where('occupancy_status', 'rented')->count(),
                'paid' => $rows->where('status', 'paid')->count(),
                'unpaid' => $rows->where('status', 'unpaid')->count() + $rows->where('status', 'partial')->count(),
                'collected_centimes' => (int) $allItems->sum('paid_centimes'),
                'remaining_centimes' => (int) $allItems->sum(fn ($i) => max(0, (int) $i->amount_centimes - (int) $i->paid_centimes)),
            ],
            'lots' => $rows->values(),
        ]);
    }

    public function updateOccupancy(Request $request, int $lot)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'accountant'], true) && ! $request->user()->is_super_admin, 403);
        $data = $request->validate([
            'occupancy_status' => ['required', 'in:owner_occupied,rented,vacant'],
            'renter_name' => ['nullable', 'string', 'max:255'],
            'renter_phone' => ['nullable', 'string', 'max:40'],
            'renter_email' => ['nullable', 'email', 'max:255'],
            'payer_type' => ['required', 'in:owner,renter'],
        ]);
        if ($data['occupancy_status'] === 'rented') {
            validator($data, ['renter_name' => ['required', 'string', 'max:255']])->validate();
        }
        $updated = DB::table('lots')->where('tenant_id', $request->user()->tenant_id)->where('id', $lot)->update([
            'occupancy_status' => $data['occupancy_status'],
            'renter_name' => $data['occupancy_status'] === 'rented' ? ($data['renter_name'] ?? null) : null,
            'renter_phone' => $data['occupancy_status'] === 'rented' ? ($data['renter_phone'] ?? null) : null,
            'renter_email' => $data['occupancy_status'] === 'rented' ? ($data['renter_email'] ?? null) : null,
            'payer_type' => $data['occupancy_status'] === 'rented' ? $data['payer_type'] : 'owner',
            'updated_at' => now(),
        ]);
        abort_if($updated === 0, 404);

        return response()->json(['message' => 'Occupation du lot mise à jour.']);
    }

    public function storeResidence(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'accountant'], true) && ! $request->user()->is_super_admin, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $tenantId = (int) $request->user()->tenant_id;
        $id = DB::table('residences')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => trim($data['name']),
            'city' => trim($data['city']),
            'address' => isset($data['address']) ? trim($data['address']) : null,
            'total_tantiemes' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['residence' => DB::table('residences')->where('tenant_id', $tenantId)->where('id', $id)->first()], 201);
    }

    public function storeLot(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'accountant'], true) && ! $request->user()->is_super_admin, 403);

        $data = $request->validate([
            'residence_id' => ['required', 'integer'],
            'reference' => ['required', 'string', 'max:40'],
            'tantiemes' => ['required', 'integer', 'min:1'],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'owner_phone' => ['nullable', 'string', 'max:30'],
        ]);

        $tenantId = (int) $request->user()->tenant_id;
        $result = DB::transaction(function () use ($data, $tenantId) {
            $residence = DB::table('residences')->where('tenant_id', $tenantId)->where('id', $data['residence_id'])->lockForUpdate()->first();
            abort_if($residence === null, 404);
            if (DB::table('lots')->where('tenant_id', $tenantId)->where('residence_id', $residence->id)->where('reference', trim($data['reference']))->exists()) {
                throw ValidationException::withMessages(['reference' => ['Cette référence de lot existe déjà dans cette résidence.']]);
            }

            $ownerQuery = DB::table('owners')->where('tenant_id', $tenantId);
            if (! empty($data['owner_email'])) {
                $ownerQuery->whereRaw('LOWER(TRIM(email)) = ?', [strtolower(trim($data['owner_email']))]);
            } else {
                $ownerQuery->whereRaw('LOWER(TRIM(full_name)) = ?', [strtolower(trim($data['owner_name']))])
                    ->where('phone', $data['owner_phone'] ?? null);
            }
            $ownerId = $ownerQuery->value('id');
            if (! $ownerId) {
                $ownerId = DB::table('owners')->insertGetId([
                    'tenant_id' => $tenantId,
                    'full_name' => trim($data['owner_name']),
                    'email' => isset($data['owner_email']) ? strtolower(trim($data['owner_email'])) : null,
                    'phone' => isset($data['owner_phone']) ? trim($data['owner_phone']) : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $lotId = DB::table('lots')->insertGetId([
                'tenant_id' => $tenantId,
                'residence_id' => $residence->id,
                'reference' => trim($data['reference']),
                'tantiemes' => $data['tantiemes'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('lot_owner')->insert([
                'tenant_id' => $tenantId,
                'lot_id' => $lotId,
                'owner_id' => $ownerId,
                'is_primary' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('residences')->where('tenant_id', $tenantId)->where('id', $residence->id)
                ->increment('total_tantiemes', (int) $data['tantiemes'], ['updated_at' => now()]);

            return ['lot' => DB::table('lots')->where('tenant_id', $tenantId)->where('id', $lotId)->first(), 'owner_id' => $ownerId];
        });

        return response()->json($result, 201);
    }
}
