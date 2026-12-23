<?php

namespace App\Http\Requests;

/** فایلِ یک قفسه‌ی قرارداد (۱۶/۱۱): همان قاعده‌های `ComplexFileRequest` به‌علاوه‌ی پوشه‌ی مقصد. */
class ShelfFileRequest extends ComplexFileRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + ['folder_id' => ['nullable', 'integer']];
    }
}
