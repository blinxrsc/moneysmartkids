<?php

namespace App\Services;

use App\Mail\VerificationCodeMail;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** FR-003: verify a parent's email or phone with a 6-digit code. */
class VerificationService
{
    public function __construct(private SmsSender $sms) {}

    /** Normalises Malaysian numbers to 60XXXXXXXXX (e.g. "012-345 6789" → "60123456789"). */
    public static function normalisePhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '6'.$digits;
        }

        return preg_match('/^60\d{8,10}$/', $digits) ? $digits : null;
    }

    /** @return string the code, returned only so test mode can show it on screen */
    public function send(User $user, string $channel): string
    {
        $destination = $channel === 'email' ? $user->email : self::normalisePhone($user->phone);
        if (! $destination) {
            throw ValidationException::withMessages(['phone' => 'Add a valid Malaysian mobile number first, e.g. 012-345 6789.']);
        }
        $recent = VerificationCode::where('user_id', $user->id)->where('channel', $channel)
            ->where('created_at', '>', now()->subSeconds(VerificationCode::RESEND_SECONDS))->exists();
        if ($recent) {
            throw ValidationException::withMessages(['code' => 'Please wait a minute before asking for another code.']);
        }
        $code = (string) random_int(100000, 999999);
        VerificationCode::where('user_id', $user->id)->where('channel', $channel)->whereNull('used_at')->delete();
        VerificationCode::create([
            'user_id' => $user->id,
            'channel' => $channel,
            'destination' => $destination,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(VerificationCode::TTL_MINUTES),
        ]);
        if ($channel === 'email') {
            Mail::to($destination)->send(new VerificationCodeMail($code, $user->name));
        } else {
            $this->sms->send($destination, "Money Smart Kids code: {$code}. Expires in 10 minutes.");
        }

        return $code;
    }

    public function verify(User $user, string $channel, string $code): void
    {
        // The transaction returns an error message instead of throwing, so a wrong
        // attempt is still counted (a throw inside it would roll the count back).
        $error = DB::transaction(function () use ($user, $channel, $code) {
            $record = VerificationCode::where('user_id', $user->id)->where('channel', $channel)->whereNull('used_at')
                ->latest('id')->lockForUpdate()->first();
            if (! $record || $record->expires_at->isPast()) {
                return 'This code has expired. Ask for a new one.';
            }
            if ($record->attempts >= VerificationCode::MAX_ATTEMPTS) {
                return 'Too many tries. Ask for a new code.';
            }
            if (! Hash::check(trim($code), $record->code_hash)) {
                $record->increment('attempts');

                return 'That code is not right. Please try again.';
            }
            $record->update(['used_at' => now()]);
            $field = $channel === 'email' ? 'email_verified_at' : 'phone_verified_at';
            $user->forceFill([$field => now()])->save();
            AuditLog::record("user.{$channel}_verified", $user);

            return null;
        });
        if ($error) {
            throw ValidationException::withMessages(['code' => $error]);
        }
    }
}
