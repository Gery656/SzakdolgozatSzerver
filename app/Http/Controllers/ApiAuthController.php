<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ApiAuthController extends Controller
{
    function register(Request $request) {
        $validated = $request->validate([
            'name' => 'required|string',
            'email' => 'required|string|email|unique:users,email',
            'password1' => ['required', Password::min(8)->letters()->numbers()->mixedCase()],
            'password2' => ['required', Password::min(8)->letters()->numbers()->mixedCase()],
            'identifier' => "required|string|min:6|max:20|unique:users,identifier"
        ]);

        if ($validated['password1']!==$validated['password2']) {
            return response()->json(['error' => 'Passwords are not matching!'], 401);
        }

        $user = User::create([
            ...$validated,
            'password' => Hash::make($validated['password1']),
        ]);

        event(new Registered($user));

        return response()->json($user, 201);
    }

    function login(Request $request) {
        $validated = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $validated['email'])->first();

        if(!$user) {
            return response()->json(['error' => 'Incorrect email or password!'], 401);
        }

        if(!Auth::attempt($validated)) {
            return response()->json(['error' => 'Incorrect email or password!'], 401);
        }

        if (!$user->hasVerifiedEmail()) {
            return response()->json(['error' => 'Email has not been verified!'], 403);
        }

        $token = $user->createToken('auth', [], now()->addWeek());

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => $user,
        ], 200);
    }
    function logout(Request $request) {

        $request->user()->currentAccessToken()->delete();

        return response(status: 204);
    }
}
