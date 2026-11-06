<?php

namespace App\Http\Requests;

use App\Models\PlatformAnnouncement;
use App\Services\Platform\PlatformAudience;
use Illuminate\Validation\Rule;

/** اطلاعیه‌ی رسمیِ پلتفرم (۱۴/۸؛ سندِ سوپر ادمین ۲۷–۲۸). پیوند فقط مسیرِ داخلی است. */
class SavePlatformAnnouncementRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:5', 'max:5000'],
            'kind' => ['required', Rule::in(array_keys(PlatformAnnouncement::KINDS))],
            'audience' => ['required', Rule::in(PlatformAudience::VALUES)],
            'complex_id' => ['nullable', 'required_if:audience,complex', 'integer', 'exists:complexes,id'],
            'link' => ['nullable', 'string', 'max:200', 'regex:#^/(?!/)[A-Za-z0-9/_\-?=&.]*$#'],
            'publish_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'body' => 'متن', 'kind' => 'نوع', 'audience' => 'مخاطب', 'complex_id' => 'مجتمع', 'link' => 'پیوند', 'publish_at' => 'زمانِ انتشار', 'expires_at' => 'زمانِ انقضا'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['link.regex' => 'پیوند باید مسیرِ داخلیِ ساکنا باشد و با / شروع شود.'];
    }
}
