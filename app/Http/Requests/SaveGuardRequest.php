<?php

namespace App\Http\Requests;

use App\Models\ComplexGuard;
use App\Support\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * کارتِ نگهبانی («جزئیات ۳»، بندِ ۱۸): یک یا چند نگهبان با شماره و تصویرِ خودشان، و برنامه‌ی شیفتی که برای همه‌شان یکی است.
 * برنامه در سرور معتبر است، نه فقط در فرم.
 */
class SaveGuardRequest extends BaseFormRequest
{
    public const MAX_PEOPLE = 10;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'people' => ['required', 'array', 'min:1', 'max:'.self::MAX_PEOPLE],
            'people.*.id' => ['nullable', 'integer'],
            'people.*.name' => ['required', 'string', 'min:2', 'max:120'],
            'people.*.phone' => ['required', 'regex:'.Phone::CONTACT],
            'people.*.show_phone' => ['sometimes', 'boolean'],
            'people.*.photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'company' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
            'employed_from' => ['required', 'date_format:Y-m-d'],
            'employed_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:employed_from'],
            'shift_pattern' => ['required', Rule::in(ComplexGuard::PATTERNS)],
            'shift_weekdays' => ['required_if:shift_pattern,weekdays', 'nullable', 'array', 'min:1', 'max:7'],
            'shift_weekdays.*' => ['integer', 'between:0,6'],
            'shift_start' => ['required_if:shift_pattern,interval', 'nullable', 'date_format:Y-m-d'],
            'shift_gap' => ['required_if:shift_pattern,interval', 'nullable', 'integer', 'between:1,60'],
            'shift_from' => ['required', 'date_format:H:i'],
            'shift_to' => ['required', 'date_format:H:i'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'people' => 'نگهبان‌ها', 'people.*.name' => 'نام و نام خانوادگی', 'people.*.phone' => 'شماره موبایل', 'people.*.photo' => 'تصویر',
            'company' => 'شرکت', 'title' => 'سمت', 'note' => 'توضیح', 'employed_from' => 'شروع استخدام', 'employed_to' => 'پایان استخدام',
            'shift_pattern' => 'روزهای شیفت', 'shift_weekdays' => 'روزهای هفته', 'shift_start' => 'تاریخ شروع به کار', 'shift_gap' => 'چند روز در میان',
            'shift_from' => 'ساعت شروع', 'shift_to' => 'ساعت پایان',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'shift_weekdays.required_if' => 'حداقل یک روز هفته را انتخاب کنید.',
            'shift_start.required_if' => 'تاریخ شروع به کار را انتخاب کنید.',
            'shift_gap.required_if' => 'فاصله‌ی روزها را بنویسید.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $people = $this->input('people');
        if (is_array($people)) {
            $this->merge(['people' => array_map(fn (mixed $person): mixed => is_array($person) && filled($person['phone'] ?? null)
                ? [...$person, 'phone' => Phone::normalize((string) $person['phone'])] : $person, $people)]);
        }
    }

    /** @return array<string, mixed> ستون‌های خودِ کارت؛ فیلدهای بی‌ربط به الگوی انتخابی پاک می‌شوند */
    public function card(): array
    {
        $data = $this->safe()->except(['people']);
        $pattern = $data['shift_pattern'];

        return [
            ...$data,
            'name' => mb_substr(implode('، ', array_column($this->people(), 'name')), 0, 500),
            'shift_weekdays' => $pattern === 'weekdays' ? array_values(array_unique(array_map('intval', $data['shift_weekdays'] ?? []))) : null,
            'shift_start' => $pattern === 'interval' ? $data['shift_start'] : null,
            'shift_gap' => $pattern === 'interval' ? $data['shift_gap'] : null,
        ];
    }

    /** @return list<array{id: int|null, name: string, phone: string, show_phone: bool, photo: UploadedFile|null}> */
    public function people(): array
    {
        return array_values(array_map(fn (array $person): array => [
            'id' => isset($person['id']) ? (int) $person['id'] : null,
            'name' => $person['name'],
            'phone' => $person['phone'],
            'show_phone' => (bool) ($person['show_phone'] ?? true),
            'photo' => $person['photo'] ?? null,
        ], $this->validated('people')));
    }
}
