<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class ApiAuthController extends Controller
{
    function register(Request $request) {
        $validator = Validator::make($request->all(),[
            'name' => 'required|string',
            'email' => 'required|string|email|unique:users,email',
            'password1' => ['required', Password::min(8)->letters()->numbers()->mixedCase()],
            'password2' => ['required', Password::min(8)->letters()->numbers()->mixedCase(),"same:password1"],
            'identifier' => "required|string|min:6|max:20|unique:users,identifier"
        ],[
            'required' => ":attribute mező kitöltése kötelező!",
            'string' => ":attribute mezőnek szövegnek kell lennie!",
            'email' => ":attribute mezőnek egy email címnek kell lennie!",
            'unique' => ":input már foglalt!",
            'min' => ":attribute mezőnek minimum :min hosszúnak kell lennie!",
            'max' => ":attribute mezőnek maximum :max hosszúnak kell lennie!",
            'password.letters' => ":attribute mezőnek betűket is kell tartalmaznia!",
            'password.numbers' => ":attribute mezőnek számokat is kell tartalmaznia!",
            'password.mixed' => ":attribute mezőnek kis- és nagybetűket is kell tartalmaznia!",
            'same' => ":attribute és :other mezőknek meg kell egyeznie!",
        ],[
            'name' => "Név",
            'email' => "Email",
            'password1' =>"Jelszó",
            'password2' => "Jelszó megismétlése",
            'identifier' => "Egyedi azonosító",
        ]);
        $validated = $validator->validated();

        $user = User::create([
            ...$validated,
            'email'=>Str::lower($validated['email']),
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

        $validated = [...$validated,'email'=>Str::lower($validated['email'])];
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

    function logoutFromEverywhere(Request $request) {

        $request->user()->tokens()->delete();

        return response(status: 204);
    }
}
