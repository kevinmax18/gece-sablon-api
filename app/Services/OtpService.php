<?php

namespace App\Services;

use App\Exceptions\EmailSendException;
use App\Mail\OtpMail;
use App\Models\EmailOtp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class OtpService
{
    public const STATUS_OK = 'OK';
    public const STATUS_INVALID = 'OTP_INVALID';
    public const STATUS_EXPIRED = 'OTP_EXPIRED';
    public const STATUS_TOO_MANY_ATTEMPTS = 'OTP_TOO_MANY_ATTEMPTS';

    public function normalizeEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    public function maskEmail(string $email): string
    {
        $normalized = $this->normalizeEmail($email);
        $parts = explode('@', $normalized, 2);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return '***';
        }

        return mb_substr($parts[0], 0, 1).'***@'.$parts[1];
    }

    public function hasActiveOtp(User $user, string $purpose): bool
    {
        return EmailOtp::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->where('expires_at', '>', now())
            ->where('attempts', '<', EmailOtp::MAX_ATTEMPTS)
            ->exists();
    }

    public function cooldownRemaining(User $user, string $purpose): int
    {
        $otp = EmailOtp::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->first();

        if (! $otp || ! $otp->last_sent_at) {
            return 0;
        }

        $elapsed = max(0, now()->timestamp - $otp->last_sent_at->timestamp);

        if ($elapsed >= EmailOtp::RESEND_COOLDOWN_SECONDS) {
            return 0;
        }

        return EmailOtp::RESEND_COOLDOWN_SECONDS - $elapsed;
    }

    /**
     * Membuat OTP baru (menggantikan OTP lama untuk user & tujuan yang sama)
     * dan mengirim email secara sinkron. Jika gagal kirim, kode yang baru
     * dibuat dibatalkan melalui rollback transaksi.
     *
     * @throws EmailSendException
     */
    public function issueAndSend(User $user, string $purpose): int
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now = now();

        DB::beginTransaction();
        try {
            EmailOtp::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'purpose' => $purpose,
                ],
                [
                    'code_hash' => Hash::make($code),
                    'attempts' => 0,
                    'expires_at' => $now->copy()->addMinutes(EmailOtp::TTL_MINUTES),
                    'last_sent_at' => $now,
                    'created_at' => $now,
                ]
            );

            Mail::to($user->email)->send(new OtpMail($code, $purpose));

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw new EmailSendException('Gagal mengirim email verifikasi.');
        }

        return EmailOtp::RESEND_COOLDOWN_SECONDS;
    }

    public function verify(User $user, string $purpose, string $code, bool $consume = true): string
    {
        $otp = EmailOtp::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->first();

        if (! $otp) {
            return self::STATUS_EXPIRED;
        }

        if (now()->greaterThan($otp->expires_at)) {
            $otp->delete();

            return self::STATUS_EXPIRED;
        }

        if ($otp->attempts >= EmailOtp::MAX_ATTEMPTS) {
            $otp->delete();

            return self::STATUS_TOO_MANY_ATTEMPTS;
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->attempts = $otp->attempts + 1;

            if ($otp->attempts >= EmailOtp::MAX_ATTEMPTS) {
                $otp->delete();

                return self::STATUS_TOO_MANY_ATTEMPTS;
            }

            $otp->save();

            return self::STATUS_INVALID;
        }

        if ($consume) {
            $otp->delete();
        }

        return self::STATUS_OK;
    }

    public function consume(User $user, string $purpose): void
    {
        EmailOtp::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->delete();
    }
}
