<?php

namespace App\Http\Requests;

use App\Models\PlatformAnnouncement;
use App\Services\Platform\PlatformAudience;
use Illuminate\Validation\Rule;

/** اطلاعیه‌ی تیم ساکنا (۱۴/۸؛ «جزئیات ۷»، بندِ ۵). با ثبت همان لحظه فرستاده می‌شود. */
class SavePlatformAnnouncementRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:5', 'max:5000'],
            'kind' => ['required', Rule::in(array_keys(PlatformAnnouncement::KINDS))],
            'kind_label' => ['nullable', 'required_if:kind,'.PlatformAnnouncement::OTHER, 'string', 'max:60'],
            'audience' => ['required', Rule::in(PlatformAudience::VALUES)],
            'complex_id' => ['nullable', 'required_if:audience,complex,manager', 'integer', 'exists:complexes,id'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'body' => 'متن', 'kind' => 'نوع', 'kind_label' => 'عنوان نوع', 'audience' => 'مخاطب', 'complex_id' => 'مجتمع'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['kind_label.required_if' => 'نوع اطلاعیه را بنویسید.', 'complex_id.required_if' => 'مجتمع را انتخاب کنید.'];
    }
}
