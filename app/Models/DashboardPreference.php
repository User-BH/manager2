<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * چینشِ ویجت‌ها و تم‌های یک حساب برای یک نوع داشبورد (مرحلهٔ ۱۶ · فاز ۵). مقدارها فقط از `DashboardPreferences` خوانده و
 * نوشته می‌شوند که کلیدِ ناشناخته را دور می‌ریزد.
 *
 * @property int $user_id
 * @property string $dashboard
 * @property list<array{key: string, visible: bool}>|null $widgets
 * @property array<string, string>|null $themes
 */
class DashboardPreference extends Model
{
    protected $fillable = ['user_id', 'dashboard', 'widgets', 'themes'];

    protected function casts(): array
    {
        return ['widgets' => 'array', 'themes' => 'array'];
    }
}
