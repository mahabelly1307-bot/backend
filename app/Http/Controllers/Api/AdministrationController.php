<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdministrationController extends Controller
{
    private const DEFAULTS = [
        'registration_enabled' => true,
        'auto_assignment_enabled' => false,
        'max_attachment_size_mb' => 10,
        'allowed_attachment_types' => AttachmentController::TYPES,
        'rating_enabled' => true,
        'rating_edit_hours' => 48,
        'low_rating_threshold' => 2,
        'email_notifications_enabled' => false,
        'database_notifications_enabled' => true,
        'push_notifications_enabled' => true,
        'sla_enabled' => true,
        'sla_warning_minutes' => 60,
        'tickets_per_page' => 15,
    ];

    public function settings(): JsonResponse
    {
        return response()->json(['data' => array_replace(self::DEFAULTS, Setting::whereIn('key', array_keys(self::DEFAULTS))
            ->get()->pluck('value', 'key')->all())]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'settings' => ['required', 'array:'.implode(',', array_keys(self::DEFAULTS)), 'min:1'],
            'settings.registration_enabled' => ['sometimes', 'boolean:strict'],
            'settings.auto_assignment_enabled' => ['sometimes', 'boolean:strict'],
            'settings.max_attachment_size_mb' => ['sometimes', 'integer', 'between:1,25'],
            'settings.allowed_attachment_types' => ['sometimes', 'array', 'list'],
            'settings.allowed_attachment_types.*' => ['distinct', Rule::in(AttachmentController::TYPES)],
            'settings.rating_enabled' => ['sometimes', 'boolean:strict'],
            'settings.rating_edit_hours' => ['sometimes', 'integer', 'between:1,168'],
            'settings.low_rating_threshold' => ['sometimes', 'numeric', 'between:1,5'],
            'settings.email_notifications_enabled' => ['sometimes', 'boolean:strict'],
            'settings.database_notifications_enabled' => ['sometimes', 'boolean:strict'],
            'settings.push_notifications_enabled' => ['sometimes', 'boolean:strict'],
            'settings.sla_enabled' => ['sometimes', 'boolean:strict'],
            'settings.sla_warning_minutes' => ['sometimes', 'integer', 'between:1,1440'],
            'settings.tickets_per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        DB::transaction(function () use ($request, $data) {
            $changes = $data['settings'];
            ksort($changes);
            foreach ($changes as $key => $value) {
                $setting = Setting::where('key', $key)->lockForUpdate()->first();
                $previous = $setting ? $setting->value : self::DEFAULTS[$key];
                if ($previous === $value) {
                    continue;
                }
                $setting = Setting::setValue($key, $value);
                AuditLog::create([
                    'user_id' => $request->user()->id, 'action' => 'setting.updated',
                    'entity_type' => Setting::class, 'entity_id' => $setting->id, 'ip_address' => $request->ip(),
                    'old_values' => [$key => $previous], 'new_values' => [$key => $value],
                ]);
            }
        }, attempts: 3);

        return $this->settings();
    }

    public function audit(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'action' => ['nullable', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = AuditLog::with('user:id,name');
        foreach ($filters as $column => $value) {
            if ($value !== null) {
                $query->where($column, $value);
            }
        }

        return response()->json($query->latest()->orderByDesc('id')->paginate(25)->withQueryString());
    }
}
