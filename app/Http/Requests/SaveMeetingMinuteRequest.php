<?php

namespace App\Http\Requests;

use App\Models\MeetingMinute;
use Illuminate\Validation\Rule;

/** ثبت و ویرایشِ صورت‌جلسه (۱۴/۷؛ سندِ مدیر ۲۱.۱، سندِ واحد ۷۹). */
class SaveMeetingMinuteRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'held_on' => ['required', 'date_format:Y-m-d'],
            'location' => ['nullable', 'string', 'max:150'],
            'attendees' => ['nullable', 'string', 'max:3000'],
            'agenda' => ['nullable', 'string', 'max:3000'],
            'summary' => ['nullable', 'string', 'max:3000'],
            'body' => ['required', 'string', 'min:5', 'max:20000'],
            'decisions' => ['nullable', 'string', 'max:5000'],
            'change_note' => ['nullable', 'string', 'max:500'],
            'visibility' => ['required', Rule::in(MeetingMinute::VISIBILITIES)],
            'unit_ids' => ['nullable', 'array', 'max:500'],
            'unit_ids.*' => ['integer'],
            'signer_ids' => ['nullable', 'array', 'max:50'],
            'signer_ids.*' => ['integer'],
            'message_poll_id' => ['nullable', 'integer'],
            'final_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'عنوان', 'held_on' => 'تاریخِ جلسه', 'location' => 'محل', 'attendees' => 'شرکت‌کنندگان', 'agenda' => 'دستورِ جلسه', 'summary' => 'خلاصه', 'body' => 'متن', 'decisions' => 'تصمیم‌ها', 'change_note' => 'دلیلِ تغییر', 'visibility' => 'نمایش', 'unit_ids' => 'واحدها', 'signer_ids' => 'تأییدکنندگان', 'message_poll_id' => 'نظرسنجی', 'final_file' => 'فایلِ نهایی'];
    }
}
