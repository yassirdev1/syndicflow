<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SuperAdminController extends Controller
{
    private function audit(Request $request, string $action, ?int $tenantId = null, array $metadata = []): void
    {
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id, 'tenant_id' => $tenantId, 'action' => $action,
            'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE), 'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 5000), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function overview(Request $request)
    {
        $tenants = Tenant::query()->select(['tenants.id', 'tenants.name as syndic_name', 'tenants.billing_email', 'tenants.phone', 'tenants.subscription_status', 'tenants.monthly_fee_centimes', 'tenants.plan', 'tenants.trial_ends_at', 'tenants.created_at'])
            ->selectSub(fn ($q) => $q->from('users as u')->select('u.name')->whereColumn('u.tenant_id', 'tenants.id')->where('u.role', 'admin')->orderBy('u.id')->limit(1), 'owner_name')
            ->selectSub(fn ($q) => $q->from('users as u')->select('u.email')->whereColumn('u.tenant_id', 'tenants.id')->where('u.role', 'admin')->orderBy('u.id')->limit(1), 'owner_email')
            ->selectSub(fn ($q) => $q->from('lots')->selectRaw('COUNT(*)')->whereColumn('lots.tenant_id', 'tenants.id'), 'lot_count')
            ->selectSub(fn ($q) => $q->from('residences')->selectRaw('COUNT(*)')->whereColumn('residences.tenant_id', 'tenants.id'), 'residence_count')
            ->orderByDesc('tenants.created_at')->get();

        return response()->json(['stats' => [
            'tenants' => Tenant::count(), 'residences' => DB::table('residences')->whereIn('tenant_id', Tenant::query()->select('id'))->count(), 'lots' => DB::table('lots')->whereIn('tenant_id', Tenant::query()->select('id'))->count(),
            'monthly_revenue_centimes' => (int) Tenant::where('subscription_status', 'active')->sum('monthly_fee_centimes'),
            'trial_revenue_centimes' => (int) Tenant::where('subscription_status', 'trial')->sum('monthly_fee_centimes'),
            'expiring_trials' => Tenant::where('subscription_status', 'trial')->whereNotNull('trial_ends_at')->whereBetween('trial_ends_at', [now(), now()->addDays(7)])->count(),
        ], 'tenants' => $tenants]);
    }

    public function createTenant(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'syndic_name' => ['required', 'string', 'max:160'], 'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'], 'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:10'], 'plan' => ['required', 'string', 'max:40'],
            'monthly_price_mad' => ['required', 'numeric', 'min:0', 'max:1000000'], 'trial_ends_at' => ['nullable', 'date'],
        ]);
        $tenant = DB::transaction(function () use ($data) {
            $tenant = Tenant::create(['name' => trim($data['syndic_name']), 'slug' => Str::slug($data['syndic_name']).'-'.Str::lower(Str::random(6)),
                'billing_email' => $data['email'], 'phone' => trim($data['phone']), 'currency' => 'MAD', 'subscription_status' => 'trial',
                'plan' => trim($data['plan']), 'monthly_fee_centimes' => (int) round((float) $data['monthly_price_mad'] * 100),
                'trial_ends_at' => $data['trial_ends_at'] ?? now()->addDays(14)]);
            User::create(['tenant_id' => $tenant->id, 'name' => trim($data['owner_name']), 'email' => $data['email'], 'phone' => trim($data['phone']),
                'password' => Hash::make($data['password']), 'role' => 'admin', 'is_super_admin' => false]);

            return $tenant;
        });
        $this->audit($request, 'tenant.created', $tenant->id, ['name' => $tenant->name, 'plan' => $tenant->plan]);

        return response()->json(['tenant' => $tenant->fresh(), 'message' => 'Espace syndic créé.'], 201);
    }

    public function updateSubscription(Request $request, int $tenantId)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['trial', 'active', 'suspended'])]]);
        $tenant = Tenant::findOrFail($tenantId);
        $before = $tenant->subscription_status;
        $tenant->update(['subscription_status' => $data['status']]);
        $this->audit($request, 'tenant.subscription_status_updated', $tenant->id, ['from' => $before, 'to' => $data['status']]);

        return response()->json(['tenant' => $tenant->only('id', 'name', 'subscription_status')]);
    }

    public function updatePlan(Request $request, int $tenantId)
    {
        $data = $request->validate(['plan' => ['required', 'string', 'max:40'], 'monthly_price_mad' => ['required', 'numeric', 'min:0', 'max:1000000'], 'trial_ends_at' => ['nullable', 'date']]);
        $tenant = Tenant::findOrFail($tenantId);
        $tenant->update(['plan' => trim($data['plan']), 'monthly_fee_centimes' => (int) round((float) $data['monthly_price_mad'] * 100), 'trial_ends_at' => $data['trial_ends_at'] ?? null]);
        $this->audit($request, 'tenant.plan_updated', $tenant->id, ['plan' => $tenant->plan, 'monthly_fee_centimes' => $tenant->monthly_fee_centimes, 'trial_ends_at' => $tenant->trial_ends_at]);

        return response()->json(['tenant' => $tenant]);
    }

    public function archiveTenant(Request $request, int $tenantId)
    {
        $request->validate(['confirmation' => ['required', 'in:ARCHIVER']]);
        $tenant = Tenant::findOrFail($tenantId);
        $name = $tenant->name;
        $tenant->delete();
        $this->audit($request, 'tenant.archived', $tenantId, ['name' => $name]);

        return response()->json(['message' => 'Syndic archivé.']);
    }

    public function workspace(Request $request, int $tenantId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        $users = DB::table('users')->where('tenant_id', $tenant->id)->where('is_super_admin', false)->orderBy('name')->get(['id', 'name', 'email', 'phone', 'role']);
        $owners = DB::table('owners')->where('tenant_id', $tenant->id)->orderBy('full_name')->get(['id', 'full_name', 'email', 'phone']);
        $residences = DB::table('residences')->where('tenant_id', $tenant->id)->orderBy('name')->get(['id', 'name', 'city', 'total_tantiemes']);
        $lots = DB::table('lots as l')->join('residences as r', 'r.id', '=', 'l.residence_id')->where('l.tenant_id', $tenant->id)->select('l.id', 'l.reference', 'l.tantiemes', 'r.name as residence', 'r.city')->orderBy('r.name')->orderBy('l.reference')->get();
        $calls = DB::table('charge_calls')->where('tenant_id', $tenant->id)->orderByDesc('created_at')->get(['id', 'reference', 'period', 'due_date', 'total_amount_centimes', 'status']);
        $payments = DB::table('payments')->where('tenant_id', $tenant->id)->orderByDesc('paid_at')->get(['id', 'reference', 'paid_at', 'amount_centimes', 'method', 'payer_type', 'paid_by_name', 'paid_by_phone', 'status']);
        $this->audit($request, 'tenant.inspected', $tenant->id, ['tenant_name' => $tenant->name]);

        return response()->json(['tenant' => $tenant->only('id', 'name', 'billing_email', 'phone', 'subscription_status', 'monthly_fee_centimes', 'plan', 'trial_ends_at', 'created_at'),
            'users' => $users, 'owners' => $owners, 'residences' => $residences, 'lots' => $lots, 'charge_calls' => $calls, 'payments' => $payments,
            'stats' => ['residences' => $residences->count(), 'lots' => $lots->count(), 'users' => $users->count(), 'monthly_revenue_centimes' => $tenant->subscription_status === 'active' ? (int) $tenant->monthly_fee_centimes : 0]]);
    }

    public function auditLogs(Request $request)
    {
        $logs = DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_user_id')->leftJoin('tenants as t', 't.id', '=', 'a.tenant_id')
            ->orderByDesc('a.created_at')->limit(300)->get(['a.id', 'a.action', 'a.metadata', 'a.ip_address', 'a.created_at', 'u.name as actor_name', 'u.email as actor_email', 't.name as tenant_name']);

        return response()->json(['logs' => $logs]);
    }
}
