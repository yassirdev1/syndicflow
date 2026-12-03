<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $now = now();
            $superAdminPassword = config('app.super_admin_password');
            $demoUserPassword = config('app.demo_user_password');
            if (! $superAdminPassword || ! $demoUserPassword) {
                throw new \RuntimeException('Set SUPER_ADMIN_PASSWORD and DEMO_USER_PASSWORD in the local environment before seeding.');
            }
            User::firstOrCreate(['email' => 'yassirbenyazza@gmail.com'], [
                'tenant_id' => null, 'name' => 'Yassir Ben Yazza', 'phone' => null, 'role' => 'super_admin', 'is_super_admin' => true,
                'password' => Hash::make($superAdminPassword), 'email_verified_at' => $now,
            ]);
            Tenant::firstOrCreate(['slug' => 'atlas-syndic'], ['name' => 'Atlas Syndic', 'billing_email' => 'admin@atlas-syndic.test', 'currency' => 'MAD', 'subscription_status' => 'trial', 'plan' => 'starter', 'monthly_fee_centimes' => 29900, 'trial_ends_at' => $now->copy()->addDays(5)]);
            Tenant::firstOrCreate(['slug' => 'rabat-gestion'], ['name' => 'Rabat Gestion', 'billing_email' => 'admin@rabat-gestion.test', 'currency' => 'MAD', 'subscription_status' => 'trial', 'plan' => 'starter', 'monthly_fee_centimes' => 29900, 'trial_ends_at' => $now->copy()->addDays(10)]);
            $tenantA = (int) DB::table('tenants')->where('slug', 'atlas-syndic')->value('id');
            $tenantB = (int) DB::table('tenants')->where('slug', 'rabat-gestion')->value('id');
            foreach ([[$tenantA, 'Yassir M.', 'admin@atlas-syndic.test', 'admin'], [$tenantA, 'Comptabilité Atlas', 'compta@atlas-syndic.test', 'accountant'], [$tenantB, 'Admin Rabat', 'admin@rabat-gestion.test', 'admin']] as [$tenant,$name,$email,$role]) {
                User::firstOrCreate(['email' => $email], ['tenant_id' => $tenant, 'name' => $name, 'role' => $role, 'password' => Hash::make($demoUserPassword), 'email_verified_at' => $now]);
            }
            $resA = $this->residence($tenantA, 'Résidence Al Waha', 'Salé', 10000);
            $resB = $this->residence($tenantB, 'Résidence Les Jardins', 'Rabat', 10000);
            $ownerA = $this->owner($tenantA, 'Amina El Mansouri', 'amina@example.test', '0612345678');
            $ownerB = $this->owner($tenantA, 'Youssef Berrada', 'youssef@example.test', '0623456789');
            $ownerC = $this->owner($tenantA, 'Mehdi Tazi', 'mehdi@example.test', '0645678901');
            $ownerD = $this->owner($tenantB, 'Salma Alaoui', 'salma@example.test', '0634567890');
            $ownerE = $this->owner($tenantB, 'Omar Chraibi', 'omar@example.test', '0645678901');
            $ownerF = $this->owner($tenantB, 'Imane Fassi', 'imane@example.test', '0656789012');
            $lotA = $this->lot($tenantA, $resA, 'A-03', 3500, $ownerA);
            $lotB = $this->lot($tenantA, $resA, 'B-12', 2500, $ownerB);
            $lotC = $this->lot($tenantA, $resA, 'A-08', 4000, $ownerC);
            $lotD = $this->lot($tenantB, $resB, 'C-07', 4000, $ownerD);
            $lotE = $this->lot($tenantB, $resB, 'D-11', 3500, $ownerE);
            $lotF = $this->lot($tenantB, $resB, 'E-02', 2500, $ownerF);
            DB::table('lots')->where('tenant_id', $tenantA)->where('id', $lotB)->update(['occupancy_status' => 'rented', 'renter_name' => 'Karim Amrani', 'renter_phone' => '0678123456', 'renter_email' => 'karim.amrani@example.test', 'payer_type' => 'renter', 'updated_at' => $now]);
            DB::table('lots')->where('tenant_id', $tenantB)->where('id', $lotE)->update(['occupancy_status' => 'rented', 'renter_name' => 'Nadia El Idrissi', 'renter_phone' => '0667123456', 'renter_email' => 'nadia.elidrissi@example.test', 'payer_type' => 'owner', 'updated_at' => $now]);
            $callId = DB::table('charge_calls')->where(['tenant_id' => $tenantA, 'reference' => 'SF-2026-ATLAS-001'])->value('id');
            if (! $callId) {
                $callId = DB::table('charge_calls')->insertGetId(['tenant_id' => $tenantA, 'residence_id' => $resA, 'reference' => 'SF-2026-ATLAS-001', 'period' => 'Novembre 2026', 'due_date' => '2026-11-30', 'total_amount_centimes' => 600000, 'status' => 'issued', 'issued_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            } else {
                DB::table('charge_calls')->where('id', $callId)->update(['period' => 'Novembre 2026', 'due_date' => '2026-11-30', 'updated_at' => $now]);
            }
            foreach ([[$lotA, 3500, 210000], [$lotB, 2500, 150000], [$lotC, 4000, 240000]] as [$lot,$tantiemes,$amount]) {
                $existing = DB::table('charge_call_items')->where(['charge_call_id' => $callId, 'lot_id' => $lot])->first();
                if (! $existing) {
                    DB::table('charge_call_items')->insert(['tenant_id' => $tenantA, 'charge_call_id' => $callId, 'lot_id' => $lot, 'tantiemes_snapshot' => $tantiemes, 'amount_centimes' => $amount, 'paid_centimes' => 0, 'created_at' => $now, 'updated_at' => $now]);
                } else {
                    DB::table('charge_call_items')->where('id', $existing->id)->update(['tantiemes_snapshot' => $tantiemes, 'amount_centimes' => $amount, 'updated_at' => $now]);
                }
            }
            $itemA = DB::table('charge_call_items')->where(['charge_call_id' => $callId, 'lot_id' => $lotA])->first();
            $paymentId = DB::table('payments')->where(['tenant_id' => $tenantA, 'reference' => 'PAY-DEMO-0001'])->value('id');
            if (! $paymentId) {
                $paymentId = DB::table('payments')->insertGetId(['tenant_id' => $tenantA, 'owner_id' => $ownerA, 'reference' => 'PAY-DEMO-0001', 'paid_at' => $now->toDateString(), 'amount_centimes' => 50000, 'method' => 'bank_transfer', 'status' => 'recorded', 'notes' => 'Paiement de démonstration', 'created_at' => $now, 'updated_at' => $now]);
                DB::table('payment_allocations')->insert(['tenant_id' => $tenantA, 'payment_id' => $paymentId, 'charge_call_item_id' => $itemA->id, 'amount_centimes' => 50000, 'created_at' => $now, 'updated_at' => $now]);
                DB::table('charge_call_items')->where('id', $itemA->id)->update(['paid_centimes' => 50000, 'updated_at' => $now]);
            }
            $adminId = DB::table('users')->where('email', 'admin@atlas-syndic.test')->value('id');
            foreach ([['late_payment', 'Impayé en retard', 'Amina El Mansouri · Lot A-03 · 1 600,00 MAD'], ['charge_call', 'Appel de fonds généré', 'SF-2026-ATLAS-001 · Novembre 2026'], ['payment', 'Nouveau paiement enregistré', 'PAY-DEMO-0001 · 500,00 MAD']] as [$type,$title,$message]) {
                $existing = DB::table('notifications')->where(['tenant_id' => $tenantA, 'type' => $type, 'title' => $title])->first();
                if ($existing) {
                    DB::table('notifications')->where('id', $existing->id)->update(['message' => $message, 'updated_at' => $now]);
                } else {
                    DB::table('notifications')->insert(['tenant_id' => $tenantA, 'user_id' => $adminId, 'type' => $type, 'title' => $title, 'message' => $message, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
            $rabatCall = DB::table('charge_calls')->where(['tenant_id' => $tenantB, 'reference' => 'SF-2026-RABAT-001'])->value('id');
            if (! $rabatCall) {
                $rabatCall = DB::table('charge_calls')->insertGetId(['tenant_id' => $tenantB, 'residence_id' => $resB, 'reference' => 'SF-2026-RABAT-001', 'period' => 'Novembre 2026', 'due_date' => '2026-11-30', 'total_amount_centimes' => 500000, 'status' => 'issued', 'issued_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            } else {
                DB::table('charge_calls')->where('id', $rabatCall)->update(['period' => 'Novembre 2026', 'due_date' => '2026-11-30', 'updated_at' => $now]);
            }
            foreach ([[$lotD, 4000, 200000], [$lotE, 3500, 175000], [$lotF, 2500, 125000]] as [$lot,$tantiemes,$amount]) {
                $existing = DB::table('charge_call_items')->where(['charge_call_id' => $rabatCall, 'lot_id' => $lot])->first();
                if (! $existing) {
                    DB::table('charge_call_items')->insert(['tenant_id' => $tenantB, 'charge_call_id' => $rabatCall, 'lot_id' => $lot, 'tantiemes_snapshot' => $tantiemes, 'amount_centimes' => $amount, 'paid_centimes' => 0, 'created_at' => $now, 'updated_at' => $now]);
                } else {
                    DB::table('charge_call_items')->where('id', $existing->id)->update(['tantiemes_snapshot' => $tantiemes, 'amount_centimes' => $amount, 'updated_at' => $now]);
                }
            }
            $rabatAdmin = DB::table('users')->where('email', 'admin@rabat-gestion.test')->value('id');
            foreach ([['late_payment', 'Impayé en retard', 'Salma Alaoui · Lot C-07 · 2 000,00 MAD'], ['charge_call', 'Appel de fonds généré', 'SF-2026-RABAT-001 · Novembre 2026']] as [$type,$title,$message]) {
                $existing = DB::table('notifications')->where(['tenant_id' => $tenantB, 'type' => $type, 'title' => $title])->first();
                if ($existing) {
                    DB::table('notifications')->where('id', $existing->id)->update(['message' => $message, 'updated_at' => $now]);
                } else {
                    DB::table('notifications')->insert(['tenant_id' => $tenantB, 'user_id' => $rabatAdmin, 'type' => $type, 'title' => $title, 'message' => $message, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        });
    }

    private function residence(int $tenant, string $name, string $city, int $total): int
    {
        $id = DB::table('residences')->where(['tenant_id' => $tenant, 'name' => $name])->value('id');

        return $id ?: DB::table('residences')->insertGetId(['tenant_id' => $tenant, 'name' => $name, 'city' => $city, 'total_tantiemes' => $total, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function owner(int $tenant, string $name, string $email, string $phone): int
    {
        $id = DB::table('owners')->where(['tenant_id' => $tenant, 'email' => $email])->value('id');

        return $id ?: DB::table('owners')->insertGetId(['tenant_id' => $tenant, 'full_name' => $name, 'email' => $email, 'phone' => $phone, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function lot(int $tenant, int $residence, string $ref, int $tantiemes, int $owner): int
    {
        $id = DB::table('lots')->where(['residence_id' => $residence, 'reference' => $ref])->value('id');
        $id = $id ?: DB::table('lots')->insertGetId(['tenant_id' => $tenant, 'residence_id' => $residence, 'reference' => $ref, 'tantiemes' => $tantiemes, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('lot_owner')->updateOrInsert(['lot_id' => $id, 'owner_id' => $owner], ['tenant_id' => $tenant, 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
