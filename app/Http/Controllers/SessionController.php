<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionController
{
    public function register(Request $request): JsonResponse
    {
        $this->prepare($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'not_regex:/[@\x00]/'],
            'email' => 'missing',
            'id' => 'missing',
            'role' => 'missing',
            'is_admin' => 'missing',
            'email_verified_at' => 'missing',
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', 'not_regex:/\x00/'],
        ]);

        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Use at most 72 bytes for your password.']);
        }

        // Never look up a visitor-supplied address or accept account authority from the client.
        $user = User::create([
            'name' => $data['name'],
            'email' => 'demo-'.Str::uuid().'@example.test',
            'password' => Hash::make($data['password']),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return $this->me($request)->setStatusCode(201);
    }

    public function login(Request $request): JsonResponse
    {
        $this->prepare($request);
        $credentials = $request->validate([
            'email' => 'required|string|email|max:254',
            'password' => ['required', 'string', 'max:72', 'not_regex:/\x00/'],
        ]);

        if (strlen($credentials['password']) > 72 || ! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }

        $request->session()->regenerate();

        return $this->me($request);
    }

    private function prepare(Request $request): void
    {
        abort_if(Auth::check(), 409, 'Sign out before switching accounts.');
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower($request->input('email'))]);
        }
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($request->user()->only(['id', 'name', 'email']));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['signedOut' => true]);
    }
}
