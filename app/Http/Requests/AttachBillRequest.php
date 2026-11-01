<?php

namespace App\Http\Requests;

/**
 * سندِ قبض (۱۴/۲؛ سندِ مدیر ۱۱.۱۰): تصویر یا PDF، نوع از محتوا و حجم محدود سمتِ سرور — همان قاعده‌ی پیوستِ درخواست‌ها.
 */
class AttachBillRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['attachment' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['attachment' => 'سندِ قبض'];
    }
}
