<?php

namespace App\Support;

use App\Models\User;

class StaffImportValues
{
    /**
     * @return array{string, string, string, string, string, string}
     */
    public static function fromUser(User $user): array
    {
        $nameParts = preg_split('/\s+/', trim((string) $user->name)) ?: [];
        $firstName = $user->first_name ?: ($nameParts[0] ?? '');
        $lastName = $user->last_name ?: (count($nameParts) > 1 ? $nameParts[array_key_last($nameParts)] : '');
        $middleName = trim((string) $user->middle_name);
        if ($middleName === '' && count($nameParts) > 2) {
            $middleName = $nameParts[1];
        }
        $middleInitial = $middleName === '' ? '' : mb_strtoupper(mb_substr($middleName, 0, 1)).'.';

        return [
            $user->employee_id ?: $user->account_id ?: '',
            $firstName,
            $middleInitial,
            $lastName,
            (string) $user->email,
            (string) $user->contact_number,
        ];
    }
}
