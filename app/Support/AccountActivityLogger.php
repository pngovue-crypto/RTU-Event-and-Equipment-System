<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AccountActivityLogger
{
    public function record(
        Request $request,
        User $actor,
        string $action,
        string $description,
        ?Model $relatedRecord = null,
    ): void {
        $sessionFingerprint = $this->sessionFingerprint($request, $action);

        ActivityLog::create([
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'role' => $actor->role,
            'action' => $action,
            'description' => $description,
            'related_type' => $relatedRecord?->getMorphClass(),
            'related_id' => $relatedRecord?->getKey(),
            'session_fingerprint' => $sessionFingerprint,
            'department' => $actor->department,
            'ip_address' => $request->ip(),
        ]);
    }

    private function sessionFingerprint(Request $request, string $action): ?string
    {
        if ($action === 'Login') {
            $fingerprint = bin2hex(random_bytes(32));
            $request->session()->put('account_activity_session_fingerprint', $fingerprint);

            return $fingerprint;
        }

        if ($action !== 'Logout') {
            return null;
        }

        $fingerprint = $request->session()->get('account_activity_session_fingerprint');

        return is_string($fingerprint) ? $fingerprint : null;
    }
}
