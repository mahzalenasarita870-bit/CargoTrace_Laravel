<?php

namespace App\Traits;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

trait Auditable
{
    public static function bootAuditable(): void
    {
        // 1. Otomatis catat saat DATA BARU dibuat (CREATED / EXCEPTION_LOGGED)
        static::created(function ($model) {
            $action = class_basename($model) === 'ShipmentException'
                ? 'EXCEPTION_LOGGED'
                : 'CREATED';

            self::recordAudit($model, $action, [], $model->getAttributes());
        });

        // 2. Otomatis catat saat DATA DIUBAH (UPDATED)
        static::updated(function ($model) {
            $dirty = $model->getDirty();
            unset($dirty['updated_at'], $dirty['created_at']);

            // Jangan buat log kalau tidak ada perubahan kolom penting
            if (empty($dirty)) {
                return;
            }

            $oldValues = [];
            $newValues = [];

            foreach ($dirty as $key => $newValue) {
                $oldValues[$key] = $model->getOriginal($key);
                $newValues[$key] = $newValue;
            }

            self::recordAudit($model, 'UPDATED', $oldValues, $newValues);
        });

        // 3. Otomatis catat saat DATA DIHAPUS (DELETED)
        static::deleted(function ($model) {
            self::recordAudit($model, 'DELETED', $model->getAttributes(), []);
        });
    }

    protected static function recordAudit($model, string $action, array $oldValues, array $newValues): void
    {
        // Hindari error saat menjalankan seeder / console command
        if (app()->runningInConsole() && !Auth::check()) {
            return;
        }

        // Rapikan format tanggal agar enak dibaca di tabel Audit Logs
        $cleanOld = self::formatAuditValues($oldValues);
        $cleanNew = self::formatAuditValues($newValues);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'action'         => $action,
            'auditable_type' => get_class($model),
            'auditable_id'   => $model->getKey(),
            'old_values'     => $cleanOld ?: null,
            'new_values'     => $cleanNew ?: null,
            'ip_address'     => request()?->ip() ?? '127.0.0.1',
        ]);
    }

    protected static function formatAuditValues(array $values): array
    {
        $ignored = ['id', 'created_at', 'updated_at', 'deleted_at'];
        $formatted = [];

        foreach ($values as $key => $val) {
            if (in_array($key, $ignored, true)) {
                continue;
            }

            if ($val instanceof \DateTimeInterface) {
                $formatted[$key] = $val->format('Y-m-d H:i:s');
            } elseif (is_bool($val)) {
                $formatted[$key] = $val ? 'Yes' : 'No';
            } else {
                $formatted[$key] = $val;
            }
        }

        return $formatted;
    }
}