<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantSubscriptionIsUsable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_super_admin) {
            $tenant = $user->tenant_id ? Tenant::find($user->tenant_id) : null;

            if (! $tenant || $tenant->subscription_status === 'suspended' || ($tenant->subscription_status === 'trial' && $tenant->trial_ends_at && Carbon::parse($tenant->trial_ends_at)->isPast())) {
                return response()->json([
                    'message' => 'Cet abonnement est suspendu ou indisponible. Contactez le support SyndicFlow.',
                ], 403);
            }
        }

        return $next($request);
    }
}
