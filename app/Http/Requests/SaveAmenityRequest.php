<?php

namespace App\Http\Requests;

use App\Enums\AmenityKind;
use App\Http\Requests\Concerns\HasWeekSchedule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** مشاع و برنامه‌ی رزروش (۱۶/۱۰؛ سندِ مدیر، «ایجاد مشاعات»). */
class SaveAmenityRequest extends BaseFormRequest
{
    use HasWeekSchedule;

    /** «با لینک» («جزئیات ۵»، بندِ ۱۱): رزرو در سایتِ دیگری است؛ روز و ساعت و قاعده نه خواسته می‌شود نه ذخیره */
    private function linked(): bool
    {
        return $this->filled('external_url');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $about = [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            // خالی یعنی از روی نام
            'kind' => ['nullable', Rule::enum(AmenityKind::class)],
            'description' => ['nullable', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:120'],
            // فقط وب؛ `javascript:` و `data:` روی دکمه‌ی همه‌ی ساکنان نمی‌نشیند
            'external_url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'is_active' => ['required', 'boolean'],
        ];

        return $this->linked() ? $about : [
            ...$about,
            ...$this->weekRules('schedule'),
            'slot_minutes' => ['required', 'integer', 'between:10,1440'],
            'gap_minutes' => ['nullable', 'integer', 'between:0,240'],
            'capacity' => ['required', 'integer', 'between:1,500'],
            'slots_per_day' => ['required', 'integer', 'between:1,20'],
            'limit_days' => ['nullable', 'integer', 'between:1,90', 'required_with:limit_period'],
            'limit_period' => ['nullable', 'integer', 'between:2,90', 'required_with:limit_days'],
            'advance_days' => ['required', 'integer', 'between:1,90'],
            'cancel_hours' => ['nullable', 'integer', 'between:0,168'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'نام', 'kind' => 'نوع', 'description' => 'توضیحات', 'location' => 'محل', 'schedule' => 'روزها و ساعت‌ها', 'schedule.*.from' => 'ساعت شروع', 'schedule.*.to' => 'ساعت پایان', 'slot_minutes' => 'مدت هر رزرو', 'gap_minutes' => 'فاصله‌ی دو نوبت', 'capacity' => 'ظرفیت', 'slots_per_day' => 'نوبت در روز', 'limit_days' => 'تعداد روز', 'limit_period' => 'دوره', 'advance_days' => 'رزرو از چند روز قبل', 'cancel_hours' => 'مهلت لغو', 'external_url' => 'لینک رزرو', 'is_active' => 'وضعیت'];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->linked() || $validator->errors()->isNotEmpty()) {
                return;
            }
            $this->checkWeek($validator, 'schedule');
            if ((int) $this->input('limit_days') > (int) $this->input('limit_period')) {
                $validator->errors()->add('limit_days', 'تعداد روز از طول دوره بیشتر است.');
            }
            // مشاعی که هیچ نوبتی ندارد کارتِ خالی می‌سازد
            $minutes = fn (string $time): int => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2) + ($time === '23:59' ? 1 : 0);
            $longest = max(array_map(fn (array $h) => $minutes($h['to']) - $minutes($h['from']), (array) $this->input('schedule')));
            if ((int) $this->input('slot_minutes') > $longest) {
                $validator->errors()->add('slot_minutes', 'مدت هر رزرو از ساعت‌های کاری همه‌ی روزها بیشتر است.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function fields(): array
    {
        $data = $this->validated();
        $data['kind'] ??= AmenityKind::guess($data['name'])->value;

        return $this->linked() ? [...$data, 'schedule' => [], 'slot_minutes' => 60, 'limit_days' => null, 'limit_period' => null] : [
            ...$data,
            'external_url' => null,
            'schedule' => $this->week('schedule'),
            'gap_minutes' => $data['gap_minutes'] ?? 0,
            'cancel_hours' => $data['cancel_hours'] ?? 0,
        ];
    }
}
