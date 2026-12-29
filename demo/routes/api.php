<?php

use App\Note;
use App\NoteController;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

Route::apiResource('notes', NoteController::class)->only(['index', 'show']);

Route::post('login', function (Request $request) {
    $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string|max:255']);
    $user = User::where('email', $credentials['email'])->first();
    abort_unless($user && Hash::check($credentials['password'], $user->password), 401, 'Invalid credentials.');

    return response()->json([
        'user' => $user,
        'token' => $user->createToken('demo')->plainTextToken,
        'abilities' => ['create' => $user->can('create', Note::class)],
    ])->header('Cache-Control', 'private, no-store');
})->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('notes', NoteController::class)->only(['store', 'update', 'destroy']);
    Route::post('logout', function (Request $request) {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    });
});
