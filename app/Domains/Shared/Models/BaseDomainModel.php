<?php

declare(strict_types=1);

namespace App\Domains\Shared\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;

abstract class BaseDomainModel extends Model
{
    /** @var array<int, string> */
    protected array $auditExcludedFields = [
        'updated_at',
        'created_at',
        'remember_token',
        'password',
    ];

    /** @var array<int, string> */
    protected array $auditMaskedFields = [];

    protected static function booted(): void
    {
        static::creating(function (Model $model): void {
            if (empty($model->getAttribute('uuid'))) {
                $model->setAttribute('uuid', (string) Str::uuid());
            }
        });

        static::created(fn (Model $model) => self::writeAuditLog($model, 'created', [], $model->getAttributes()));
        static::updated(fn (Model $model) => self::writeAuditLog($model, 'updated', $model->getOriginal(), $model->getChanges()));
        static::deleted(fn (Model $model) => self::writeAuditLog($model, 'deleted', $model->getOriginal(), []));
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    protected static function writeAuditLog(Model $model, string $action, array $oldValues, array $newValues): void
    {
        if (! DB::getSchemaBuilder()->hasTable('audit_logs')) {
            return;
        }

        $auditLogId = DB::table('audit_logs')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'actor_user_id' => Auth::id(),
            'legal_entity_id' => $model->getAttribute('legal_entity_id'),
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'action' => $action,
            'ip_address' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 500),
            'occurred_at' => now('UTC'),
        ]);

        $excluded = $model instanceof self ? $model->auditExcludedFields : [];
        $masked = $model instanceof self ? $model->auditMaskedFields : [];

        $keys = array_unique(array_merge(array_keys($oldValues), array_keys($newValues)));
        $details = [];

        foreach ($keys as $field) {
            if (in_array($field, $excluded, true)) {
                continue;
            }

            $old = $oldValues[$field] ?? null;
            $new = $newValues[$field] ?? null;

            if ($action === 'updated' && $old === $new) {
                continue;
            }

            $isSensitive = in_array($field, $masked, true);

            $details[] = [
                'audit_log_id' => $auditLogId,
                'field_name' => $field,
                'old_value' => $isSensitive && $old !== null ? '[REDACTED]' : (is_scalar($old) ? (string) $old : json_encode($old)),
                'new_value' => $isSensitive && $new !== null ? '[REDACTED]' : (is_scalar($new) ? (string) $new : json_encode($new)),
            ];
        }

        if ($details !== []) {
            DB::table('audit_log_details')->insert($details);
        }
    }
}
