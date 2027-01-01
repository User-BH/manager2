<?php

namespace App\Http\Requests;

/** صدای اعلان («جزئیات ۸»، بندِ ۵): فقط برای خودِ درخواست‌کننده */
class NotificationSoundRequest extends BaseFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean'], 'user_id' => ['prohibited']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['enabled' => 'صدای اعلان'];
    }
}
