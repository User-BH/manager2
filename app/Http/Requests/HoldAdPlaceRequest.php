<?php

namespace App\Http\Requests;

/** انتخابِ یک جای تبلیغ؛ مبلغ و مدت هرگز از درخواست نمی‌آید */
class HoldAdPlaceRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'place' => ['required', 'integer', 'between:1,50'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['place' => 'جا', 'unit_id' => 'واحد', 'title' => 'عنوان تبلیغ', 'note' => 'توضیحات'];
    }
}
