<?php

namespace App\Providers;

use App\Models\ChargeCall;
use App\Models\ChargeCallItem;
use App\Models\Lot;
use App\Models\LotOwner;
use App\Models\Owner;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Residence;
use App\Policies\TenantOwnedPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(3)->by($request->ip()));
        foreach ([Residence::class, Lot::class, LotOwner::class, Owner::class, ChargeCall::class, ChargeCallItem::class, Payment::class, PaymentAllocation::class] as $model) {
            Gate::policy($model, TenantOwnedPolicy::class);
        }
    }
}
