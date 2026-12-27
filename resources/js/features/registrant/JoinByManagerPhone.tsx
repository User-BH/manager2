import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, Send } from 'lucide-react'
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

const PHONE_PATTERN = /^09\d{9}$/

/**
 * پیوستن با شماره‌ی موبایلِ مدیر (R21b).
 *
 * 🔴 سامانه نمی‌گوید این شماره مدیرِ مجتمعی هست یا نه («جزئیات ۳»، بندِ ۳): وگرنه هر کسی می‌توانست با همین فرم بفهمد شماره‌ی
 * چه کسی مدیر است. پاسخِ ارسال برای هر شماره یکی است.
 */
export function JoinByManagerPhone() {
  const [phone, setPhoneState] = useState(readPhone)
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
  async function send() {
    if (sending) return
    setSending(true)
    try {
      await api('/join-requests', {
        method: 'POST',
        body: { phone },
      })
      setPhone('')
      void client.invalidateQueries({ queryKey: queryKeys.joinRequests.all() })
      void alertSuccess(
        'درخواست ارسال شد',
        'اگر این شماره برای مدیر مجتمع باشد، درخواست را می‌بیند و با تأیید او داشبورد واحدتان باز می‌شود.',
      )
    } catch (error) {
      if (error instanceof ApiError && error.code === 'join_request.cooldown')
        toastError(error.message)
      else alertError(error, 'ارسال درخواست ممکن نشد.')
    } finally {
      setSending(false)
    }
  }

  const complete = PHONE_PATTERN.test(phone)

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

        <p
          id="manager-phone-status"
          className="min-h-5 text-xs"
          style={{ color: 'var(--text-tertiary)' }}
        >
          {complete
            ? 'پیش از ارسال، شماره را یک بار دیگر بررسی کنید.'
            : 'شماره‌ی ۱۱ رقمی را کامل وارد کنید.'}
        </p>
      </div>

      <button
        type="button"
        disabled={!complete || sending}
        onClick={() => void send()}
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
