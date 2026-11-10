import { useEffect, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Building2, Loader2, Send, X } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { ApiError } from '@/shared/lib/apiError'
import { alertError, alertSuccess, toastError } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { toAsciiDigits } from '@/shared/lib/inputFilters'

/** شماره‌ی نیمه‌کاره با رفتن به بخشِ دیگرِ سایدبار پاک نمی‌شود (۱۵/۵؛ سندِ داشبوردِ اولیه ۲.۳) */
const DRAFT_KEY = 'sakena.join-phone'

function readPhone(): string {
  try {
    return (sessionStorage.getItem(DRAFT_KEY) ?? '').replace(/\D/g, '').slice(0, 11)
  } catch {
    return ''
  }
}

function writePhone(value: string) {
  try {
    if (value) sessionStorage.setItem(DRAFT_KEY, value)
    else sessionStorage.removeItem(DRAFT_KEY)
  } catch {
    // بی پیش‌نویس هم کار می‌کند
  }
}

interface LookupResult {
  found: boolean
  complexName: string | null
  /** مجتمع‌هایی که این شماره اکنون مدیرشان است (۱۲/۳) — مدیرِ چند مجتمع بیش از یکی دارد */
  complexes?: { id: number; name: string }[]
}

/** پاسخِ سرور، همراهِ شماره‌ای که برایش پرسیده شده. */
interface Answer extends LookupResult {
  phone: string
}

const PHONE_PATTERN = /^09\d{9}$/

/**
 * پیوستن با شماره‌ی موبایلِ مدیر (R21b).
 *
 * ─── چرا اعتبارسنجیِ لحظه‌ای ───────────────────────────────────────────────
 * کاربر دارد **نام و شماره‌ی خودش** را برای کسی می‌فرستد. اگر شماره را
 * اشتباه بزند، آن اطلاعات به مجتمعِ غریبه می‌رود و دیگر برنمی‌گردد. پس پیش
 * از فعال‌شدنِ دکمه، سرور تایید می‌کند که شماره واقعاً مالِ مدیرِ یک مجتمع
 * است و **نامِ همان مجتمع** زیرِ اینپوت نوشته می‌شود تا کاربر خودش تشخیص
 * بدهد درست است یا نه.
 *
 * مدیرِ چند مجتمع (۱۲/۳): نامِ همه‌ی مجتمع‌هایش نشان داده می‌شود و کاربر خودش یکی را برمی‌گزیند؛ درخواست به
 * مجتمعِ حدسی نمی‌رود و سرور بی انتخاب ردش می‌کند (`join_request.choose_complex`).
 */
export function JoinByManagerPhone() {
  const [phone, setPhoneState] = useState(readPhone)
  const [answer, setAnswer] = useState<Answer | null>(null)
  const [choice, setChoice] = useState<{ phone: string; id: number } | null>(null)
  const [sending, setSending] = useState(false)
  const client = useQueryClient()
  const setPhone = (value: string) => {
    setPhoneState(value)
    writePhone(value)
  }

  /*
   * پیامِ موفقیت فقط پس از پاسخِ موفقِ سرور (سند ۹.۴)؛ محدودیتِ ۷۲ ساعته Toast است و فرم باز می‌ماند تا شماره‌ی دیگری
   * بفرستد (سند ۱۰.۲). شماره پس از ارسالِ موفق پاک می‌شود تا درخواستِ بعدی با شماره‌ی دیگر ساده باشد.
   */
  async function send(chosenId: number | null) {
    if (sending) return
    setSending(true)
    try {
      await api('/join-requests', {
        method: 'POST',
        body: chosenId === null ? { phone } : { phone, complex_id: chosenId },
      })
      setPhone('')
      void client.invalidateQueries({ queryKey: queryKeys.joinRequests.all() })
      void alertSuccess(
        'درخواست ارسال شد',
        'درخواست شما با موفقیت ارسال شد. پس از بررسی و تأیید مدیر مجتمع، عضویت شما فعال خواهد شد.',
      )
    } catch (error) {
      if (error instanceof ApiError && error.code === 'join_request.cooldown')
        toastError(error.message)
      else alertError(error, 'ارسالِ درخواست ممکن نشد.')
    } finally {
      setSending(false)
    }
  }

  const complete = PHONE_PATTERN.test(phone)

  /*
   * پاسخ همراهِ شماره‌ای که برایش گرفته شده نگه داشته می‌شود، و فقط وقتی
   * نمایش داده می‌شود که با شماره‌ی فعلی بخواند.
   *
   * ساده‌تر این بود که در افکت `setResult(null)` بزنیم، ولی آن هم رندرِ
   * آبشاری می‌سازد و هم لحظه‌ای پاسخِ شماره‌ی قبلی را زیرِ شماره‌ی جدید نشان
   * می‌دهد. مشتق‌کردن هر دو را حل می‌کند.
   */
  const current = answer?.phone === phone ? answer : null
  const checking = complete && current === null
  const options = current?.found ? (current.complexes ?? []) : []
  const several = options.length > 1
  // انتخاب هم مثلِ پاسخ به شماره بسته است: با عوض شدنِ شماره انتخابِ قبلی معنا ندارد
  const chosen = several && choice?.phone === phone ? choice.id : null
  const ready = current?.found === true && (!several || chosen !== null)

  useEffect(() => {
    if (!complete) return

    /*
     * مکثِ کوتاه پیش از پرسیدن: بدونِ آن هر کاراکتر یک درخواست می‌شد و
     * محدودیتِ نرخِ سرور کاربرِ کاملاً عادی را می‌بست.
     */
    const controller = new AbortController()
    const asked = phone

    const timer = setTimeout(() => {
      api<LookupResult>(`/join-requests/lookup?phone=${asked}`, { signal: controller.signal })
        .then((data) => setAnswer({ ...data, phone: asked }))
        .catch(() => setAnswer({ found: false, complexName: null, complexes: [], phone: asked }))
    }, 400)

    return () => {
      clearTimeout(timer)
      controller.abort()
    }
  }, [phone, complete])

  return (
    <section
      className="flex flex-col gap-3 rounded-2xl border p-4"
      style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
    >
      <div>
        <p className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
          شماره‌ی مدیر ساختمان را دارید؟
        </p>
        <p className="mt-1 text-[13px] leading-6" style={{ color: 'var(--text-secondary)' }}>
          شماره‌ی موبایل مدیر مجتمع را وارد کنید تا درخواست عضویت برایش فرستاده شود.
        </p>
      </div>

      <div className="flex flex-col gap-1.5">
        <label htmlFor="manager-phone" className="sr-only">
          شماره موبایل مدیر مجتمع
        </label>
        <input
          id="manager-phone"
          type="text"
          inputMode="numeric"
          maxLength={11}
          placeholder="۰۹xxxxxxxxx"
          value={phone}
          onChange={(event) => setPhone(toAsciiDigits(event.target.value).replace(/\D/g, ''))}
          className="field rounded-xl px-3.5 py-2.5 text-sm tabular-nums"
          aria-describedby="manager-phone-status"
        />

        {/* وضعیتِ زیرِ اینپوت: همان چیزی که کاربر باید پیش از ارسال ببیند */}
        <p id="manager-phone-status" className="min-h-5 text-xs" aria-live="polite">
          {!complete ? (
            <span style={{ color: 'var(--text-tertiary)' }}>
              شماره‌ی ۱۱ رقمی را کامل وارد کنید.
            </span>
          ) : checking ? (
            <span
              className="inline-flex items-center gap-1.5"
              style={{ color: 'var(--text-tertiary)' }}
            >
              <Loader2 size={12} className="animate-spin" />
              در حال بررسی…
            </span>
          ) : current?.found && several ? (
            <span style={{ color: 'var(--text-secondary)' }}>
              این شماره مدیر چند مجتمع است؛ مجتمع خودتان را انتخاب کنید.
            </span>
          ) : current?.found ? (
            <span
              className="inline-flex items-center gap-1.5 font-semibold"
              style={{ color: 'var(--color-brand-600)' }}
            >
              <Building2 size={12} />
              {current.complexName}
            </span>
          ) : current ? (
            <span
              className="inline-flex items-center gap-1.5"
              style={{ color: 'var(--color-danger)' }}
            >
              <X size={12} />
              این شماره متعلق به هیچ مدیر مجتمعی نیست.
            </span>
          ) : null}
        </p>

        {several ? (
          <fieldset className="flex flex-col gap-1.5">
            <legend className="sr-only">مجتمع مقصد</legend>
            {options.map((option) => (
              <label
                key={option.id}
                className="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-[13px] font-semibold"
                style={{
                  borderColor:
                    chosen === option.id ? 'var(--color-brand-500)' : 'var(--border-default)',
                  color: 'var(--text-primary)',
                }}
              >
                <input
                  type="radio"
                  name="join-complex"
                  value={option.id}
                  checked={chosen === option.id}
                  onChange={() => setChoice({ phone, id: option.id })}
                />
                <Building2 size={12} style={{ color: 'var(--color-brand-600)' }} />
                {option.name}
              </label>
            ))}
          </fieldset>
        ) : null}
      </div>

      <button
        type="button"
        // دکمه فقط وقتی باز می‌شود که سرور مجتمع را تایید کرده — و اگر چند مجتمع است، کاربر یکی را برگزیده — باشد
        disabled={!ready || sending}
        onClick={() => void send(chosen)}
        className="self-start rounded-xl px-4 py-2 text-xs font-bold text-white transition-opacity disabled:cursor-not-allowed disabled:opacity-45"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        <span className="inline-flex items-center gap-1.5">
          {sending ? <Loader2 size={14} className="animate-spin" /> : <Send size={14} />}
          ارسال درخواست
        </span>
      </button>
    </section>
  )
}
