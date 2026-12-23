<?php

namespace App\Http\Requests;

use App\Enums\AccountState;
use App\Enums\ComplexType;
use App\Models\User;
use App\Services\Subscription\UnitPricing;
use Illuminate\Validation\Rule;

/**
 * شروعِ پرداختِ اشتراک از درگاه.
 *
 * از `SubscriptionCheckoutController.php::start()` بیرون کشیده شد (R9b). قواعد کلمه‌به‌کلمه همان‌اند؛ این
 * جابه‌جایی عمداً رفتار را عوض نمی‌کند.
 */
class StartCheckoutRequest extends BaseFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // افزایشِ واحد (۱۶/۳) پلن نمی‌خواهد: پلنِ دوره‌ی جاری می‌ماند
            'plan' => [$this->wantsUnits() ? 'nullable' : 'required', 'string'],
            /*
             * مدتِ اشتراک (۱۳/۶، بندِ ۱۶): فقط از هشت مدت (۱۵/۳)؛ قیمتش را سرور از جدول می‌خواند. خالی فقط برای تبِ بازِ نسخه‌ی پیشین
             * (همان مدتی که آن صفحه نشان می‌داد) — یک چرخه‌ی استقرار، سپس اجباری.
             */
            // ۱۶/۲–۱۶/۳: خرید، تمدید و تغییر فقط با شش مدتِ تعرفه‌ی واحدمحور (خالی فقط برای تبِ بازِ نسخه‌ی پیشین: یک ماه)
            'months' => [$this->needsComplex() ? 'required' : 'nullable', 'integer', Rule::in(UnitPricing::durations())],
            // مجتمعِ تازه و افزایشِ واحد: تعدادِ واحد؛ تمدید و تغییر با همان تعدادِ ویرایش‌شده‌ی مجتمع (سرور)
            'units' => [$this->needsComplex() || $this->wantsUnits() ? 'required' : 'nullable', 'integer', 'min:1', 'max:'.UnitPricing::MAX_UNITS],
            // تأییدِ صریحِ «تغییرِ پلن» (بندِ ۲۲): بی آن تغییر ساخته نمی‌شود؛ برای تمدیدِ همان پلن بی‌اثر
            'confirm_change' => ['nullable', 'boolean'],

            /*
             * «مجتمعِ تازه» یا «تمدیدِ همین مجتمع» (مرحلهٔ ۱۰ · فاز ۵). عضوِ یک مجتمع هم حالا مجتمعِ تازه
             * می‌خرد، پس دیگر نمی‌شود هدف را فقط از «حسابِ اولیه است یا نه» فهمید. حسابِ اولیه همیشه
             * مجتمعِ تازه است، هر چه فرستاده باشد.
             */
            'purpose' => ['nullable', Rule::in(['renewal', 'new_complex', 'units'])],

            /*
             * خریدارِ «حالتِ اولیه» با همین خرید مجتمعش را می‌سازد (مرحلهٔ ۹ · فاز ۴)؛
             * برای مدیرِ فعلی (تمدید) بی‌معناست و نادیده گرفته می‌شود — مثلِ
             * `UploadSubscriptionReceiptRequest`. نوع اجباری است، نه پیش‌فرضِ «مسکونی».
             */
            'complex_name' => [$this->needsComplex() ? 'required' : 'nullable', 'string', 'min:3', 'max:150'],
            'complex_type' => [$this->needsComplex() ? 'required' : 'nullable', Rule::in(ComplexType::values())],
            'complex_address' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'plan' => 'پلن',
            'months' => 'مدتِ اشتراک',
            'units' => 'تعدادِ واحد',
            'complex_name' => 'نام مجتمع',
            'complex_type' => 'نوع مجتمع',
            'complex_address' => 'نشانی مجتمع',
        ];
    }

    public function months(): ?int
    {
        return $this->filled('months') ? (int) $this->input('months') : null;
    }

    public function units(): int
    {
        return (int) $this->input('units');
    }

    /** آیا این خرید مجتمعِ تازه می‌سازد؟ حسابِ اولیه همیشه؛ عضو فقط با `purpose=new_complex`. */
    public function wantsNewComplex(): bool
    {
        return $this->needsComplex();
    }

    /** افزایشِ تعدادِ واحدِ همین مجتمع (۱۶/۳) — هرگز برای حسابِ اولیه، که مجتمعی ندارد */
    public function wantsUnits(): bool
    {
        return ! $this->needsComplex() && $this->input('purpose') === 'units';
    }

    private function needsComplex(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && (AccountState::of($user) === AccountState::Initial || $this->input('purpose') === 'new_complex');
    }
}
