<?php

namespace App\Http\Controllers;

use App\Exceptions\EmailSendException;
use App\Mail\PasswordChangedMail;
use App\Models\EmailOtp;
use App\Models\Notification;
use App\Models\Order;
use App\Models\User;
use App\Models\WorkshopSetting;
use App\Rules\InvalidPhone;
use App\Rules\NoHtml;
use App\Rules\StrongPassword;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

class AuthController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
    ) {}

    /** Register hanya membuat akun PELANGGAN tanpa token dan mengirim OTP verifikasi email. */
    public function register(Request $request): JsonResponse
    {
        $request->merge([
            'email' => $this->otpService->normalizeEmail($request->input('email')),
            'phone' => is_string($request->input('phone'))
                ? InvalidPhone::normalize($request->input('phone'))
                : $request->input('phone'),
        ]);

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:100', NoHtml::strict()],
            'email'    => 'required|email|max:150|unique:users,email',
            'phone'    => ['required', 'string', 'max:20', new InvalidPhone(), 'unique:users,phone'],
            'password' => ['required', 'string', new StrongPassword($request->input('email'))],
        ]);

        $workshopWhatsapp = WorkshopSetting::normalizedWhatsapp();
        if ($workshopWhatsapp !== null && $data['phone'] === $workshopWhatsapp) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor HP ini tidak dapat digunakan untuk akun pelanggan.',
                'code'    => 'PHONE_RESERVED',
                'errors'  => [
                    'phone' => ['Nomor HP ini tidak dapat digunakan untuk akun pelanggan.'],
                ],
            ], 422);
        }

        try {
            $resendAfter = DB::transaction(function () use ($data) {
                $user = new User([
                    'name'     => $data['name'],
                    'email'    => $data['email'],
                    'phone'    => $data['phone'],
                    'password' => $data['password'], // di-hash otomatis (cast 'hashed')
                ]);
                $user->role = 'customer';
                $user->is_active = true;
                $user->save();

                return $this->otpService->issueAndSend($user, EmailOtp::PURPOSE_EMAIL_VERIFICATION);
            });
        } catch (EmailSendException) {
            return $this->emailSendFailedResponse();
        }

        return response()->json([
            'success' => true,
            'message' => 'Pendaftaran berhasil. Silakan verifikasi email Anda.',
            'data'    => [
                'email_masked' => $this->otpService->maskEmail($data['email']),
                'resend_after' => $resendAfter,
            ],
        ], 201);
    }

    /** Login hanya dengan EMAIL. Role berasal dari server. */
    public function login(Request $request): JsonResponse
    {
        $request->merge([
            'login' => $this->otpService->normalizeEmail($request->input('login')),
        ]);

        $data = $request->validate([
            'login'       => 'required|email',
            'password'    => 'required|string',
            'device_name' => ['nullable', 'string', 'max:60', NoHtml::strict()],
        ]);

        $user = User::where('email', $data['login'])->first();

        if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau kata sandi salah.',
            ], 401);
        }

        if ($user->email_verified_at === null) {
            $remaining = $this->otpService->cooldownRemaining($user, EmailOtp::PURPOSE_EMAIL_VERIFICATION);

            if ($remaining === 0 && ! $this->otpService->hasActiveOtp($user, EmailOtp::PURPOSE_EMAIL_VERIFICATION)) {
                try {
                    $remaining = $this->otpService->issueAndSend($user, EmailOtp::PURPOSE_EMAIL_VERIFICATION);
                } catch (EmailSendException) {
                    return $this->emailSendFailedResponse();
                }
            }

            return response()->json([
                'success' => false,
                'message' => 'Email belum terverifikasi.',
                'code'    => 'EMAIL_NOT_VERIFIED',
                'data'    => [
                    'email_masked' => $this->otpService->maskEmail($user->email),
                    'resend_after' => $remaining,
                ],
            ], 403);
        }

        $deviceName = isset($data['device_name']) && trim($data['device_name']) !== ''
            ? trim($data['device_name'])
            : 'Android';

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data'    => $this->payload($user, $deviceName),
        ]);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $request->merge([
            'email' => $this->otpService->normalizeEmail($request->input('email')),
        ]);

        $data = $request->validate([
            'email' => 'required|email',
            'code'  => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! $user->is_active || $user->email_verified_at !== null) {
            return response()->json([
                'success' => false,
                'message' => 'Kode verifikasi sudah kedaluwarsa atau tidak berlaku.',
                'code'    => 'OTP_EXPIRED',
            ], 422);
        }

        $status = $this->otpService->verify($user, EmailOtp::PURPOSE_EMAIL_VERIFICATION, $data['code']);

        if ($status !== OtpService::STATUS_OK) {
            return $this->otpErrorResponse($status);
        }

        $user->email_verified_at = now();
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Email berhasil diverifikasi. Silakan masuk.',
        ]);
    }

    public function resendEmailVerification(Request $request): JsonResponse
    {
        $request->merge([
            'email' => $this->otpService->normalizeEmail($request->input('email')),
        ]);

        $data = $request->validate([
            'email' => 'required|email',
        ]);

        $masked = $this->otpService->maskEmail($data['email']);
        $user = User::where('email', $data['email'])->first();

        if ($user && $user->is_active && $user->email_verified_at === null) {
            $remaining = $this->otpService->cooldownRemaining($user, EmailOtp::PURPOSE_EMAIL_VERIFICATION);

            if ($remaining > 0) {
                return response()->json([
                    'success'     => false,
                    'message'     => 'Tunggu sebelum mengirim ulang kode.',
                    'code'        => 'OTP_RESEND_TOO_SOON',
                    'retry_after' => $remaining,
                ], 429);
            }

            try {
                $this->otpService->issueAndSend($user, EmailOtp::PURPOSE_EMAIL_VERIFICATION);
            } catch (EmailSendException) {
                return $this->emailSendFailedResponse();
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Jika email terdaftar dan belum terverifikasi, kode OTP telah dikirim.',
            'data'    => [
                'email_masked' => $masked,
                'resend_after' => EmailOtp::RESEND_COOLDOWN_SECONDS,
            ],
        ]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->merge([
            'email' => $this->otpService->normalizeEmail($request->input('email')),
        ]);

        $data = $request->validate([
            'email' => 'required|email',
        ]);

        $key1m = 'forgot-1m|'.$data['email'];
        $key1h = 'forgot-1h|'.$data['email'];
        $rateLimited = RateLimiter::tooManyAttempts($key1m, 1) || RateLimiter::tooManyAttempts($key1h, 5);

        $user = User::where('email', $data['email'])->first();

        if (! $rateLimited && $user && $user->is_active) {
            RateLimiter::hit($key1m, 60);
            RateLimiter::hit($key1h, 3600);

            try {
                $this->otpService->issueAndSend($user, EmailOtp::PURPOSE_PASSWORD_RESET);
            } catch (EmailSendException) {
                return $this->emailSendFailedResponse();
            }
        } elseif (! app()->runningUnitTests()) {
            usleep(random_int(150_000, 300_000));
        }

        return response()->json([
            'success' => true,
            'message' => 'Jika email terdaftar, kode verifikasi telah dikirim ke email Anda.',
            'data'    => [
                'resend_after' => EmailOtp::RESEND_COOLDOWN_SECONDS,
            ],
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->merge([
            'email' => $this->otpService->normalizeEmail($request->input('email')),
        ]);

        $data = $request->validate([
            'email'    => 'required|email',
            'code'     => ['required', 'string', 'regex:/^\d{6}$/'],
            'password' => ['required', 'string', 'confirmed', new StrongPassword($request->input('email'))],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Kode verifikasi sudah kedaluwarsa atau tidak berlaku.',
                'code'    => 'OTP_EXPIRED',
            ], 422);
        }

        $status = $this->otpService->verify($user, EmailOtp::PURPOSE_PASSWORD_RESET, $data['code'], false);

        if ($status !== OtpService::STATUS_OK) {
            return $this->otpErrorResponse($status);
        }

        if (Hash::check($data['password'], $user->password)) {
            return response()->json([
                'message' => 'Kata sandi baru harus berbeda dari kata sandi lama.',
                'errors'  => [
                    'password' => ['Kata sandi baru harus berbeda dari kata sandi lama.'],
                ],
            ], 422);
        }

        $this->otpService->consume($user, EmailOtp::PURPOSE_PASSWORD_RESET);

        $user->password = $data['password'];
        if ($user->email_verified_at === null) {
            $user->email_verified_at = now();
        }
        $user->save();

        // Cabut semua token Sanctum agar semua sesi perangkat lain tertutup.
        $user->tokens()->delete();

        try {
            Mail::to($user->email)->send(new PasswordChangedMail($user->role));
        } catch (\Throwable) {
            // Kegagalan kirim email pemberitahuan tidak membatalkan reset kata sandi.
        }

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi berhasil diatur ulang. Silakan masuk dengan kata sandi baru.',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()->delete();
        $user->deviceTokens()->delete();

        return response()->json(['success' => true, 'message' => 'Logout berhasil.']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:sanctum'],
            'password'         => ['required', 'string', 'confirmed', 'different:current_password', new StrongPassword($user->email)],
        ]);

        $user->password = $data['password'];
        $user->save();

        $currentTokenId = $user->currentAccessToken()?->id;
        if ($currentTokenId !== null) {
            $user->tokens()->whereKeyNot($currentTokenId)->delete();
        }

        try {
            Mail::to($user->email)->send(new PasswordChangedMail($user->role));
        } catch (\Throwable) {
            // Kegagalan kirim email pemberitahuan tidak membatalkan perubahan kata sandi.
        }

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi berhasil diubah.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data'    => [
                'id'          => $user->id,
                'name'        => $user->name,
                'email'       => $user->email,
                'phone'       => $user->phone,
                'role'        => $user->role,
                'avatar_path' => $user->avatar_path,
            ],
        ]);
    }

    /** Pelanggan menghapus akunnya sendiri. Admin & Owner ditolak 403 oleh middleware role:customer. */
    public function destroyMe(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role !== 'customer') {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses ke data ini.',
            ], 403);
        }

        $request->validate([
            'password' => ['required', 'string', 'current_password:sanctum'],
        ]);

        $activeOrdersCount = Order::where('user_id', $user->id)
            ->whereNotIn('status', ['SELESAI', 'DIBATALKAN'])
            ->count();

        if ($activeOrdersCount > 0) {
            return response()->json([
                'success'             => false,
                'message'             => "Akun tidak dapat dihapus karena masih memiliki {$activeOrdersCount} pesanan aktif.",
                'code'                => 'ACCOUNT_HAS_ACTIVE_ORDERS',
                'active_orders_count' => $activeOrdersCount,
            ], 409);
        }

        $avatarPath = $user->avatar_path;

        DB::transaction(function () use ($user) {
            Order::where('user_id', $user->id)->update(['user_id' => null]);
            Notification::where('user_id', $user->id)->delete();
            EmailOtp::where('user_id', $user->id)->delete();
            $user->deviceTokens()->delete();
            $user->tokens()->delete();
            $user->delete();
        });

        if ($avatarPath) {
            Storage::disk('public')->delete($avatarPath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dihapus.',
        ]);
    }

    private function payload(User $user, string $deviceName = 'Android'): array
    {
        return [
            'token' => $user->createToken($deviceName, ['*'], now()->addDays(7))->plainTextToken,
            'user'  => $user,
        ];
    }

    private function otpErrorResponse(string $status): JsonResponse
    {
        return match ($status) {
            OtpService::STATUS_TOO_MANY_ATTEMPTS => response()->json([
                'success' => false,
                'message' => 'Terlalu banyak percobaan salah. Silakan minta kode baru.',
                'code'    => 'OTP_TOO_MANY_ATTEMPTS',
            ], 429),
            OtpService::STATUS_INVALID => response()->json([
                'success' => false,
                'message' => 'Kode verifikasi salah.',
                'code'    => 'OTP_INVALID',
            ], 422),
            default => response()->json([
                'success' => false,
                'message' => 'Kode verifikasi sudah kedaluwarsa atau tidak berlaku.',
                'code'    => 'OTP_EXPIRED',
            ], 422),
        };
    }

    private function emailSendFailedResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Gagal mengirim email verifikasi. Silakan coba lagi nanti.',
            'code'    => 'EMAIL_SEND_FAILED',
        ], 503);
    }
}
