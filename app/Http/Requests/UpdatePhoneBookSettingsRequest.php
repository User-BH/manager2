<?php

namespace App\Http\Requests;

/** نمایشِ شماره‌ی ساکنان به ساکنانِ دیگر در دفترچه‌ی تلفن (۱۴/۵؛ سندِ واحد ۲۱) — پیش‌فرض بسته. */
class UpdatePhoneBookSettingsRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['show_residents' => ['required', 'boolean']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['show_residents' => 'نمایشِ شماره‌ی ساکنان'];
    }
}
