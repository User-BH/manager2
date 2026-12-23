<?php

namespace App\Http\Requests;

/**
 * قواعدِ ساخت و ویرایشِ اطلاعیه.
 *
 * `store` و `update` هر دو از همین کلاس استفاده می‌کنند چون قواعدشان یکی است؛
 * اگر روزی فرق کردند، `UpdateAnnouncementRequest` از این ارث می‌برد و فقط
 * تفاوت‌ها را بازنویسی می‌کند — نه اینکه کلِ قواعد کپی شود.
 */
class StoreAnnouncementRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            // مخاطب پنج حالتِ ثابت دارد و با enum سمتِ مدل جور است؛ واحدها و افراد را کنترلر با همین مجتمع می‌سنجد
            'audience' => ['required', 'in:all,owners,tenants,units,people'],
            'unit_ids' => ['nullable', 'array', 'max:500'],
            'unit_ids.*' => ['integer'],
            'user_ids' => ['nullable', 'array', 'max:500'],
            'user_ids.*' => ['integer'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'is_pinned' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'عنوان',
            'body' => 'متن',
            'audience' => 'مخاطب',
            'unit_ids' => 'واحدها',
            'user_ids' => 'افراد',
            'expires_on' => 'تاریخِ انقضا',
            'is_pinned' => 'سنجاق‌شده',
        ];
    }
}
