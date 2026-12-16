<?php

namespace App\Services\Governance;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLoggerService
{
    /**
     * Sensitive keys that must NEVER be persisted in audit logs.
     *
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'remember_token',
        'secret',
        'api_key',
        'authorization',
        'cookie',
        'credit_card',
        'pin',
    ];

    /**
     * Append an immutable audit log entry with automatic secret redaction.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function log(
        int $companyId,
        string $module,
        string $action,
        string $subjectType,
        ?int $subjectId = null,
        ?User $actor = null,
        ?int $branchId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null,
    ): AuditLog {
        $req = $request ?? (app()->bound('request') ? app('request') : null);

        return AuditLog::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'user_id' => $actor?->id,
            'module' => strtolower(trim($module)),
            'action' => trim($action),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'old_values' => $oldValues !== null ? $this->redact($oldValues) : null,
            'new_values' => $newValues !== null ? $this->redact($newValues) : null,
            'ip_address' => $req instanceof Request ? $req->ip() : null,
            'user_agent' => $req instanceof Request ? substr((string) $req->userAgent(), 0, 500) : null,
            'created_at' => now('UTC'),
        ]);
    }

    /**
     * Recursively redact sensitive keys so passwords/tokens/secrets are never stored.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public function redact(array $data): array
    {
        $sanitized = [];
        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            $isSecret = false;
            foreach (self::REDACTED_KEYS as $secretKey) {
                if (str_contains($lowerKey, $secretKey)) {
                    $isSecret = true;
                    break;
                }
            }

            if ($isSecret) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->redact($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}
