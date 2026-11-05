<?php

namespace App\Http\Requests;

/** امتیازِ ساکن به سرویس (۱۴/۶؛ سندِ واحد ۶۴). */
class RateServiceRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'score' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['score' => 'امتیاز', 'comment' => 'توضیح'];
    }
}
