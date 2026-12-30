import { useState } from 'react'
import { ChevronDown, Plus, Trash2, X } from 'lucide-react'
import { DateTimeField } from '@/shared/ui/JalaliDatePicker'
import { cn } from '@/shared/lib/cn'
import { toPersianDigits } from '@/shared/lib/format'
import { PollIcon } from './chatIcons'

/**
 * یک گزینه‌ی نظرسنجی در حالتِ پیش‌نویس.
 *
 * ⚠️ چرا `id` دارد و صرفاً رشته نیست:
 * گزینه‌ها را کاربر **اضافه و حذف** می‌کند. با کلیدِ اندیسی، حذفِ گزینه‌ی
 * دوم از چهارتا باعث می‌شد React گرهِ DOMِ اندیسِ ۲ را برای چیزی که قبلاً
 * اندیسِ ۳ بود بازاستفاده کند — یعنی فوکوس و مکانِ نشانگرِ کاربر روی ردیفِ
 * اشتباه می‌ماند و اگر وسطِ تایپ بود، ادامه‌ی تایپش به گزینه‌ی دیگری
 * می‌رفت. شناسه‌ی پایدار این را از ریشه می‌بندد.
 *
 * `id` فقط سمتِ کلاینت است و هرگز به سرور نمی‌رود؛ API همچنان آرایه‌ی
 * رشته می‌گیرد.
 */
export interface PollOptionDraft {
  id: number
  text: string
}

let nextOptionId = 0

/** گزینه‌ی خالیِ تازه با شناسه‌ی یکتا. */
export function emptyOption(): PollOptionDraft {
  return { id: nextOptionId++, text: '' }
}

export interface PollDraft {
  question: string
  options: PollOptionDraft[]
  /** چه کسانی حقِ رأی دارند (R24). */
  voterScope: 'residents' | 'owners' | 'tenants'
  /** رأی چطور شمرده می‌شود (R24). */
  weightMode: 'per_person' | 'per_unit' | 'by_area'
  /** حد نصابِ مشارکت به درصد؛ رشته‌ی خالی یعنی بدونِ حد نصاب. */
  quorumPercent: string
  allowChange: boolean
  /** چندگزینه‌ای (۱۰/۱۱): بیشترینِ انتخاب؛ «1» یعنی تک‌گزینه‌ای */
  maxSelections: string
  /** مهلتِ رأی‌گیری به شکلِ `datetime-local`؛ خالی یعنی بی‌مهلت. */
  closesAt: string
}

/**
 * ⚠️ تابع است نه ثابت.
 *
 * با ثابتِ اشتراکی، هر نظرسنجیِ تازه همان دو شناسه‌ی قبلی را می‌گرفت و
 * React گزینه‌های نظرسنجیِ قبلی را با تازه یکی می‌دید.
 */
export function emptyPoll(): PollDraft {
  return {
    question: '',
    options: [emptyOption(), emptyOption()],
    // پیش‌فرض‌ها عمداً همان نظرسنجیِ ساده‌ی R23b‌اند
    voterScope: 'residents',
    weightMode: 'per_person',
    quorumPercent: '',
    allowChange: true,
    maxSelections: '1',
    closesAt: '',
  }
}

/** حداقل/حداکثرِ گزینه‌ها — عمداً همان قیدِ `StoreMessageRequest`. */
const MIN_OPTIONS = 2
const MAX_OPTIONS = 10

const SCOPES: Array<{ value: PollDraft['voterScope']; label: string }> = [
  { value: 'residents', label: 'همه‌ی اعضا' },
  { value: 'owners', label: 'فقط مالکان' },
  { value: 'tenants', label: 'فقط مستأجران' },
]

const WEIGHTS: Array<{ value: PollDraft['weightMode']; label: string; hint: string }> = [
  { value: 'per_person', label: 'هر نفر یک رأی', hint: 'نظرسنجی سلیقه‌ای' },
  { value: 'per_unit', label: 'هر واحد یک رأی', hint: 'تصمیم مشترک' },
  { value: 'by_area', label: 'وزنی بر اساس متراژ', hint: 'تصمیم هزینه‌بر' },
]

/**
 * ساختِ نظرسنجی توسط مدیر (R23b) با تنظیماتِ حرفه‌ای (R24).
 *
 * فرمِ جدا ندارد و بخشی از همان فرمِ ارسالِ پیام است، چون نظرسنجی هم یک
 * **پیام** است: مخاطبش را همان انتخابگرِ گیرنده (R23a) تعیین می‌کند و
 * مدیر می‌تواند نظرسنجی را فقط برای چند واحد بفرستد.
 *
 * تنظیماتِ حرفه‌ای پشتِ یک آکاردئون بسته‌اند: نظرسنجیِ روزمره با یک سوال و
 * دو گزینه ساخته می‌شود و نباید پنج تصمیمِ اضافه جلوی مدیر بگذارد.
 */
export function PollComposer({
  draft,
  onChange,
  onClose,
}: {
  draft: PollDraft
  onChange: (draft: PollDraft) => void
  onClose: () => void
}) {
  const [showSettings, setShowSettings] = useState(false)
  const patch = (next: Partial<PollDraft>) => onChange({ ...draft, ...next })
  const full = draft.options.length >= MAX_OPTIONS

  // آنچه الان انتخاب شده، کنارِ عنوانِ بسته: مدیر بی باز کردنش می‌داند رأی چطور گرفته می‌شود
  const summary = [
    SCOPES.find((scope) => scope.value === draft.voterScope)?.label,
    WEIGHTS.find((weight) => weight.value === draft.weightMode)?.label,
  ]
    .filter(Boolean)
    .join(' · ')

  return (
    <section className="poll-form" aria-label="نظرسنجی تازه">
      <header className="flex items-center gap-2.5">
        <span className="poll-form-badge">
          <PollIcon size={20} />
        </span>
        <span className="min-w-0 flex-1">
          <span className="block text-body font-bold" style={{ color: 'var(--text-primary)' }}>
            نظرسنجی تازه
          </span>
          <span className="block text-tiny" style={{ color: 'var(--text-tertiary)' }}>
            سؤال و گزینه‌ها را بنویسید و دکمه‌ی ارسال را بزنید.
          </span>
        </span>
        <button
          type="button"
          onClick={onClose}
          aria-label="حذف نظرسنجی"
          title="حذف نظرسنجی"
          className="poll-form-icon"
        >
          <X size={18} />
        </button>
      </header>

      <input
        value={draft.question}
        onChange={(event) => patch({ question: event.target.value })}
        maxLength={255}
        aria-label="سوال نظرسنجی"
        placeholder="سوال نظرسنجی…"
        className="field poll-form-question"
      />

      <ul className="flex flex-col gap-2">
        {draft.options.map((option, index) => (
          <li key={option.id} className="field poll-form-option">
            <span className="poll-form-number" aria-hidden="true">
              {toPersianDigits(index + 1)}
            </span>
            <input
              value={option.text}
              onChange={(event) =>
                patch({
                  options: draft.options.map((current) =>
                    current.id === option.id ? { ...current, text: event.target.value } : current,
                  ),
                })
              }
              maxLength={120}
              aria-label={`گزینه ${index + 1}`}
              placeholder={`گزینه ${index + 1}`}
              className="min-w-0 flex-1 bg-transparent py-2 text-small outline-none"
              style={{ color: 'var(--text-primary)' }}
            />
            {draft.options.length > MIN_OPTIONS && (
              <button
                type="button"
                onClick={() =>
                  patch({ options: draft.options.filter((current) => current.id !== option.id) })
                }
                aria-label={`حذف گزینه ${index + 1}`}
                className="poll-form-icon"
              >
                <Trash2 size={15} />
              </button>
            )}
          </li>
        ))}
      </ul>

      {!full && (
        <button
          type="button"
          onClick={() => patch({ options: [...draft.options, emptyOption()] })}
          className="poll-form-add"
        >
          <Plus size={16} />
          افزودن گزینه
        </button>
      )}

      <button
        type="button"
        onClick={() => setShowSettings((open) => !open)}
        aria-expanded={showSettings}
        className="poll-form-toggle"
      >
        <span className="min-w-0 flex-1 text-right">
          <span className="block text-small font-bold" style={{ color: 'var(--text-primary)' }}>
            تنظیمات رأی‌گیری
          </span>
          <span className="block truncate text-tiny" style={{ color: 'var(--text-tertiary)' }}>
            {summary}
          </span>
        </span>
        <ChevronDown
          size={18}
          className={cn('shrink-0 transition-transform', showSettings && 'rotate-180')}
        />
      </button>

      {showSettings && (
        <div className="flex flex-col gap-4">
          <fieldset>
            <legend className="poll-form-label">حق رأی با</legend>
            <div className="poll-form-segments">
              {SCOPES.map((scope) => (
                <label key={scope.value} className="poll-form-segment">
                  <input
                    type="radio"
                    name="poll-scope"
                    className="sr-only"
                    checked={draft.voterScope === scope.value}
                    onChange={() => patch({ voterScope: scope.value })}
                  />
                  {scope.label}
                </label>
              ))}
            </div>
          </fieldset>

          <fieldset>
            <legend className="poll-form-label">شمارش رأی</legend>
            <div className="grid gap-2 sm:grid-cols-3">
              {WEIGHTS.map((weight) => (
                <label key={weight.value} className="poll-form-card">
                  <input
                    type="radio"
                    name="poll-weight"
                    className="sr-only"
                    checked={draft.weightMode === weight.value}
                    onChange={() => patch({ weightMode: weight.value })}
                  />
                  <span className="block text-small font-bold">{weight.label}</span>
                  <span className="block text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {weight.hint}
                  </span>
                </label>
              ))}
            </div>
          </fieldset>

          <div className="grid gap-3 sm:grid-cols-2">
            <label>
              <span className="poll-form-label">حد نصاب مشارکت (٪)</span>
              <input
                type="number"
                min={1}
                max={100}
                value={draft.quorumPercent}
                onChange={(event) => patch({ quorumPercent: event.target.value })}
                placeholder="بدون حد نصاب"
                className="field w-full rounded-xl px-3 py-2 text-small"
              />
            </label>

            <label>
              <span className="poll-form-label">حداکثر گزینه‌ی قابل انتخاب</span>
              <select
                value={draft.maxSelections}
                onChange={(event) => patch({ maxSelections: event.target.value })}
                aria-label="حداکثر گزینه‌ی قابل انتخاب"
                className="field w-full rounded-xl px-3 py-2 text-small"
              >
                {/* شمارِ مجاز ۱ تا n — کلید خودِ عدد است، نه جایگاهِ گزینه‌ای که حذف‌شدنی است */}
                {Array.from({ length: draft.options.length }, (_, index) => index + 1).map(
                  (count) => (
                    <option key={count} value={String(count)}>
                      {count === 1 ? 'یک (تک‌گزینه‌ای)' : toPersianDigits(count)}
                    </option>
                  ),
                )}
              </select>
            </label>
          </div>

          <DateTimeField
            label="مهلت رأی‌گیری"
            value={draft.closesAt}
            onChange={(closesAt) => patch({ closesAt })}
          />

          <label className="poll-form-switch">
            <span className="min-w-0 flex-1">رأی بعد از ثبت قابل تغییر نباشد</span>
            <input
              type="checkbox"
              checked={!draft.allowChange}
              onChange={(event) => patch({ allowChange: !event.target.checked })}
              className="peer sr-only"
            />
            <span className="poll-form-knob" aria-hidden="true" />
          </label>
        </div>
      )}
    </section>
  )
}
