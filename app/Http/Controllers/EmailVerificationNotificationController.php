<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification notification.
     */
    public function store(Request $request)
    {
        $validated = $request->validate(['email' =>"required|email"]);
        $user = User::where('email',Str::lower($validated['email']))->first();

        if (!$user) {
            return response()->json(["status"=>"success"],202);
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json(["status"=>"success"],202);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(["status"=>"success"],202);
    }
}
