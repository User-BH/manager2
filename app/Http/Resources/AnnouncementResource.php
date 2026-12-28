<?php

namespace App\Http\Resources;

use App\Enums\AnnouncementAudience;
use App\Models\Announcement;
use App\Models\ComplexFile;
use App\Services\Operations\ComplexFiles;
use App\Services\Operations\ServiceSchedule;
use App\Support\Jalali;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * شکلِ اطلاعیه در پاسخِ API.
 *
 * ─── چرا Resource و نه آرایه‌ی دستی در کنترلر؟ ─────────────────────────────
 * پیش از این هر کنترلر متدِ `present()` خودش را داشت. مشکلش این بود که وقتی
 * یک فیلد اضافه می‌شد، باید همه‌ی جاهایی که همان مدل را برمی‌گرداندند دستی
 * پیدا و به‌روز می‌شدند — و یادرفتنش خطایی بود که فقط در زمانِ اجرا دیده
 * می‌شد.
 *
 * ─── قاعده‌ی نام‌گذاری ──────────────────────────────────────────────────────
 * کلیدها camelCase‌اند چون مصرف‌کننده‌شان TypeScript است. تبدیل در همین لایه
 * انجام می‌شود، نه در فرانت؛ این‌طور نامِ فیلد در قرارداد API ثابت است و
 * تغییرِ نامِ ستونِ دیتابیس فرانت را نمی‌شکند.
 *
 * @property-read Announcement $resource
 */
class AnnouncementResource extends JsonResource
{
    /**
     * وضعیتِ خواندن از بیرون تزریق می‌شود.
     *
     * دلیلش: «خوانده‌شده» ویژگیِ خودِ اطلاعیه نیست، رابطه‌ی اطلاعیه با
     * *کاربرِ درخواست‌دهنده* است. اگر خودِ Resource آن را می‌خواند، برای هر
     * ردیف یک کوئریِ اضافه می‌رفت (مسئله‌ی N+1).
     *
     * @param  array<int, ComplexFile>  $files  پیوست‌ها؛ یک کوئری برای همه‌ی صفحه
     */
    public function __construct(Announcement $resource, private readonly bool $isRead = true, private readonly array $files = [])
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'title' => $this->resource->title,
            'body' => $this->resource->body,
            'audience' => $this->resource->audience->value,
            'audienceLabel' => $this->resource->audience->label(),
            'isPinned' => (bool) $this->resource->is_pinned,
            'isActive' => (bool) $this->resource->is_active,
            'isRead' => $this->isRead,
            // تاریخ و ساعت (۱۶/۱۰) همیشه شمسی و آماده‌ی نمایش بیرون می‌رود؛ فرانت تقویم ندارد
            'publishedAt' => $this->resource->published_at
                ? Jalali::dateTime($this->resource->published_at)
                : null,
            'expiresOn' => $this->resource->expires_on?->toDateString(),
            'expiresOnLabel' => $this->resource->expires_on ? Jalali::date($this->resource->expires_on->toDateString()) : null,
            'isExpired' => $this->resource->expires_on !== null && $this->resource->expires_on->toDateString() < ServiceSchedule::today()->toDateString(),
            'editedAt' => $this->resource->edited_at ? Jalali::dateTime($this->resource->edited_at) : null,
            // نسخه‌ی قبلیِ رابط (PWA ِ بازمانده در گوشی) همین دو را می‌خواند
            'attachmentName' => array_values($this->files)[0]->name ?? null,
            'attachmentUrl' => isset(array_values($this->files)[0]) ? '/api/v1/announcements/files/'.array_values($this->files)[0]->id : null,
            'files' => array_map(fn (ComplexFile $f): array => ComplexFiles::present($f, '/api/v1/announcements/files'), array_values($this->files)),
            'recipients' => $this->recipients(),
            'userIds' => $this->resource->audience === AnnouncementAudience::People ? $this->resource->people->pluck('id')->values() : [],
            'unitIds' => $this->resource->audience === AnnouncementAudience::Units ? $this->resource->visibleUnits->pluck('id')->values() : [],
        ];
    }

    /** «تاریخ، ساعت و دریافت‌کنندگانِ این اطلاعیه» (سندِ مدیر و واحد) — نام و شماره‌ی واحد، نه تلفن */
    private function recipients(): string
    {
        return match ($this->resource->audience) {
            AnnouncementAudience::Units => 'واحد '.$this->resource->visibleUnits->pluck('unit_number')->implode('، '),
            AnnouncementAudience::People => $this->resource->people->pluck('name')->implode('، '),
            default => $this->resource->audience->label(),
        };
    }
}
