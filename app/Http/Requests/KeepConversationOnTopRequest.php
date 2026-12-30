<?php

namespace App\Http\Requests;

/** بالا نگه داشتنِ گفت‌وگو در فهرستِ مدیر («جزئیات ۶»، بندِ ۲). در داشبوردِ واحد نیست: گفت‌وگوهایش چند تا بیشتر نیستند. */
class KeepConversationOnTopRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->role->isAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['top' => ['required', 'boolean']];
    }
}
