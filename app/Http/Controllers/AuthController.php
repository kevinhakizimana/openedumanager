<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        if (User::query()->exists()) {
            abort(403, 'La création initiale est déjà terminée. Un directeur doit inviter les autres membres du personnel.');
        }

        $data = $request->validate([
            'school_name' => ['required', 'string', 'max:160'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $school = School::create([
                'name' => $data['school_name'],
                'code' => Str::upper(Str::random(8)),
            ]);

            return $school->users()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => 'directeur',
                'is_active' => true,
            ]);
        });

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['user' => $user->only('id', 'name', 'email', 'role'), 'school' => $user->school->only('id', 'name', 'currency')], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'Adresse e-mail ou mot de passe incorrect.']);
        }

        $request->session()->regenerate();
        if (! $request->user()->is_active || ! $request->user()->school_id) {
            Auth::logout();
            $request->session()->invalidate();
            throw ValidationException::withMessages(['email' => 'Ce compte est désactivé ou ne dépend d’aucun établissement.']);
        }

        return response()->json(['user' => $request->user()->only('id', 'name', 'email', 'role'), 'school' => $request->user()->school->only('id', 'name', 'currency')]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user()?->only('id', 'name', 'email', 'role'),
            'school' => $request->user()?->school?->only('id', 'name', 'currency'),
            'setup_required' => ! User::query()->exists(),
        ]);
    }
}
