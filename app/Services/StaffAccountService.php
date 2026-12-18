<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Str;

/** Creates staff logins (licensee owners, teachers) with a one-time temporary password. */
class StaffAccountService
{
    /** @return array{0: User, 1: string} the user and the temporary password to hand over once */
    public function create(string $role, string $name, string $email, ?string $phone, ?int $centreId = null): array
    {
        $temp = Str::password(12, symbols: false);
        $user = User::create([
            'name' => $name,
            'email' => strtolower($email),
            'phone' => $phone,
            'role' => $role,
            'centre_id' => $centreId,
            'password' => $temp,
            'must_change_password' => true,
            'is_active' => true,
        ]);
        AuditLog::record("{$role}.created", $user, ['name' => $name, 'email' => $user->email, 'centre_id' => $centreId]);

        return [$user, $temp];
    }

    public function resetPassword(User $user): string
    {
        $temp = Str::password(12, symbols: false);
        $user->update(['password' => $temp, 'must_change_password' => true]);
        AuditLog::record('user.password_reset', $user);

        return $temp;
    }
}
