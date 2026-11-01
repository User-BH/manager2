<?php

namespace App\Http\Requests;

/**
 * ابطالِ قبض با دلیل (۱۴/۲؛ سندِ مدیر ۱۱.۱۱: «ابطال باید شاملِ دلیل… باشد»).
 */
class VoidBillRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => 'دلیلِ ابطال'];
    }
}
