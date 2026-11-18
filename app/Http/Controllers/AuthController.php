<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\EventTimerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    private const IDLE_SECONDS = 3600;

    private const REMEMBER_IDLE_SECONDS = 43200;

    public function login(LoginRequest $request): JsonResponse
    {
        $identifier = $request->validated('login');
        $isEmail = $request->identifierIsEmail();

        $user = $isEmail
            ? User::query()->with('company')->whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)])->first()
            : User::query()->with('company')->where('login', mb_strtolower($identifier))->first();

        if ($isEmail && $user && $user->email_verified_at === null) {
            return response()->json(['message' => __('Email is not verified.')], 403);
        }

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            return response()->json(['message' => __('Invalid credentials.')], 401);
        }

        $user->update(['last_login' => now()]);

        $remember = $request->boolean('remember_me');
        $expiresIn = $remember ? self::REMEMBER_IDLE_SECONDS : self::IDLE_SECONDS;

        return response()->json([
            'token' => $user->createToken($remember ? 'remember' : 'api')->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => $expiresIn,
            'user' => UserResource::make($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => UserResource::make($request->user()->loadMissing('company')),
        ]);
    }

    public function logout(Request $request, EventTimerService $timers): JsonResponse
    {
        $timers->pauseAllFor($request->user());
        $request->user()->currentAccessToken()->delete();
        Auth::guard('sanctum')->forgetUser();

        return response()->json(['message' => __('Logged out.')]);
    }

    public function logoutAll(Request $request, EventTimerService $timers): JsonResponse
    {
        $timers->pauseAllFor($request->user());
        $request->user()->tokens()->delete();
        Auth::guard('sanctum')->forgetUser();

        return response()->json(['message' => __('Logged out from all devices.')]);
    }
}
