<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Setting;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'app_name' => 'SupportDesk',
            'app_language' => 'fr',
            'timezone' => 'Africa/Casablanca',

            'registration_enabled' => true,
            'auto_assignment_enabled' => false,

            'max_attachment_size_mb' => 10,

            'allowed_attachment_types' => [
                'jpg', 'jpeg', 'png', 'pdf',
                'docx', 'xlsx', 'txt',
            ],

            'rating_enabled' => true,
            'rating_edit_hours' => 48,
            'low_rating_threshold' => 2,

            'email_notifications_enabled' => true,
            'database_notifications_enabled' => true,

            'sla_enabled' => true,
            'tickets_per_page' => 15,

            'maintenance_mode' => false,
        ];

        foreach ($settings as $key => $value) {
            Setting::firstOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }
    }
}