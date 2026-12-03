<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private function userPayload(User $user): array
    {
        return $user->only('id', 'name', 'email', 'phone', 'tenant_id', 'role', 'is_super_admin');
    }

    public function login(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => ['Identifiants invalides.']]);
        }

        $request->session()->regenerate();
        $user = $request->user();

        if (! $user->is_super_admin && $user->tenant_id) {
            $tenant = Tenant::find($user->tenant_id);
            if (! $tenant || $tenant->subscription_status === 'suspended') {
                Auth::logout();
                $request->session()->invalidate();
                throw ValidationException::withMessages(['email' => ['Cet espace syndic est suspendu. Contactez le support.']]);
            }
        }

        return response()->json(['user' => $this->userPayload($user)]);
    }

    public function register(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'name' => trim((string) $request->input('name')),
            'syndic_name' => trim((string) $request->input('syndic_name')),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120', 'regex:/^\p{L}[\p{L}\s.-]*\s+\p{L}[\p{L}\s.-]*$/u'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'confirmed', 'min:10'],
            'syndic_name' => ['required', 'string', 'max:160'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $tenant = Tenant::create([
                'name' => $data['syndic_name'],
                'slug' => str()->slug($data['syndic_name']).'-'.str()->lower(str()->random(5)),
                'billing_email' => $data['email'],
                'phone' => $data['phone'],
                'currency' => 'MAD',
                'subscription_status' => 'trial',
                'monthly_fee_centimes' => 29900,
            ]);

            return User::create([
                'tenant_id' => $tenant->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => Hash::make($data['password']),
                'role' => 'admin',
                'is_super_admin' => false,
            ]);
        });

        Auth::login($user);
        $request->session()->regenerate();

        try {
            Mail::raw(
                "Bonjour {$user->name},\n\nVotre espace {$data['syndic_name']} sur SyndicFlow est prêt. Vous pouvez vous connecter avec {$user->email}.\n\nBienvenue !",
                fn ($message) => $message->to($user->email, $user->name)->subject('Bienvenue sur SyndicFlow')
            );
        } catch (\Throwable $exception) {
            Log::warning('Welcome email could not be delivered; registration succeeded.', ['user_id' => $user->id, 'error' => $exception->getMessage()]);
        }

        return response()->json(['user' => $this->userPayload($user)], 201);
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Déconnexion réussie.']);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'user' => $this->userPayload($user),
            'tenant' => $user->tenant_id ? Tenant::find($user->tenant_id)?->only('id', 'name', 'slug', 'subscription_status') : null,
        ]);
    }

    public function team(Request $request)
    {
        abort_unless($request->user()->role === 'admin' && ! $request->user()->is_super_admin, 403);

        return response()->json([
            'users' => User::query()->where('tenant_id', $request->user()->tenant_id)
                ->orderBy('name')->get(['id', 'name', 'email', 'phone', 'role', 'created_at']),
        ]);
    }

    public function addTeamMember(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        abort_unless($request->user()->role === 'admin' && ! $request->user()->is_super_admin, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'min:10'],
            'role' => ['required', 'in:admin,accountant,coproprietaire'],
        ]);

        $user = User::create([
            ...$data,
            'tenant_id' => $request->user()->tenant_id,
            'password' => Hash::make($data['password']),
            'is_super_admin' => false,
        ]);

        return response()->json(['user' => $this->userPayload($user)], 201);
    }
}
