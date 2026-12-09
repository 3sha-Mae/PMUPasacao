<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (! Auth::attempt($data)) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        $user = Auth::user();
        $token = $user->createToken('pmu-token')->plainTextToken;

        return response()->json([
            'user' => new UserResource($user->load('roles', 'permissions')),
            'token' => $token,
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $mailer = config('mail.default');
        if (! app()->environment('testing') && in_array(config("mail.mailers.{$mailer}.transport"), [null, 'log', 'array'], true)) {
            return response()->json(['message' => 'Password reset email is currently unavailable. Contact the Port Manager for help.'], 503);
        }

        try {
            Password::sendResetLink(['email' => $this->passwordResetEmail($data['email'])]);
        } catch (TransportExceptionInterface $exception) {
            Log::error('Password reset mail transport failed.', ['type' => $exception::class]);
        }

        return response()->json(['message' => 'If an account matches that email, check your inbox and spam folder for a reset link.']);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email|max:255',
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'password_confirmation' => 'required|string',
        ]);
        $data['email'] = $this->passwordResetEmail($data['email']);

        $status = Password::reset(
            $data,
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->setRememberToken(Str::random(60));
                $user->save();
            }
        );

        return $status === Password::PASSWORD_RESET
            ? response()->json(['message' => 'Password has been reset.'])
            : response()->json(['message' => 'This reset link is invalid or expired. Request a new reset link.'], 400);
    }

    private function passwordResetEmail(string $email): string
    {
        $email = trim($email);

        return User::query()->where('email', $email)->value('email')
            ?? User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->value('email')
            ?? $email;
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out']);
    }

    public function me(Request $request)
    {
        return new UserResource($request->user()->load('roles', 'permissions'));
    }

    public function uploadProfilePicture(Request $request)
    {
        $validated = $request->validate([
            'profile_picture' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $user = $request->user();

        if ($user->profile_picture && Storage::disk('public')->exists($user->profile_picture)) {
            Storage::disk('public')->delete($user->profile_picture);
        }

        $path = $request->file('profile_picture')->store('profile-pictures', 'public');

        

        $user->update(['profile_picture' => $path]);

        return response()->json([
            'message' => 'Profile picture updated successfully',
            'user' => new UserResource($user->load('roles', 'permissions')),
        ]);
    }
}
