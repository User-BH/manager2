<?php

namespace App\Http\Requests;

/** گزارشِ مشکلِ ساکن (۱۴/۶؛ سندِ واحد ۷۰): تاریخ، موضوع، شرح و پیوستِ اختیاری. */
class StoreOperationReportRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject_type' => ['required', 'in:service,guard'],
            'subject_id' => ['required_if:subject_type,service', 'nullable', 'integer'],
            'topic' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:5', 'max:3000'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['subject_type' => 'نوع', 'subject_id' => 'موضوع', 'topic' => 'موضوع', 'body' => 'شرح', 'occurred_on' => 'تاریخ', 'attachment' => 'پیوست'];
    }
}
