import { useEffect, useState } from 'react'
import { CreditCard, Loader2 } from 'lucide-react'
import { alertInfo } from '@/shared/lib/alert'

/**
 * دکمه‌ی «انتقال به درگاه» — پرداختِ یک قبض (`PayBillPage`)، چند قبضِ یک‌جا (`MyBillsPage`، ۱۶/۸) و جای تبلیغ («جزئیات ۴»، بندِ ۱۰).
 *
 * فرمِ واقعیِ مرورگر است، نه `fetch`: مرورگر باید از سایتِ ما خارج و به بانک منتقل شود.
 *
 * 🔴 قفلِ دکمه (مرحلهٔ ۵، فاز ۴ — بند ۲۴): هر POST یک درخواستِ تازه به بانک می‌زند و `ref_id` را بازنویسی می‌کند؛ اگر
 * مرورگر با refِ **اول** برگردد در حالی که دیتابیس refِ **دوم** را دارد، پرداختِ موفقِ بانکی «ناموفق» ثبت می‌شود.
 *
 * ⚠️ بازگشت با دکمهٔ back نباید دکمه را مرده رها کند (بند ۲۹): مرورگر صفحه را از bfcache با همان state برمی‌گرداند.
 */
export function GatewayForm({
  action,
  billIds = [],
  fields = {},
  label = 'انتقال به درگاه بانکی',
}: {
  action: string
  billIds?: number[]
  /** فیلدهای پنهانِ دیگر */
  fields?: Record<string, string>
  label?: string
}) {
  const [leavingToGateway, setLeavingToGateway] = useState(false)

  useEffect(() => {
    function unlock(event: PageTransitionEvent) {
      if (event.persisted) setLeavingToGateway(false)
    }

    window.addEventListener('pageshow', unlock)

    return () => window.removeEventListener('pageshow', unlock)
  }, [])

  const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''

  return (
    <form method="POST" action={action} onSubmit={() => setLeavingToGateway(true)}>
      <input type="hidden" name="_token" value={csrf} />
      {billIds.map((id) => (
        <input key={id} type="hidden" name="bill_ids[]" value={id} />
      ))}
      {Object.entries(fields).map(([name, value]) => (
        <input key={name} type="hidden" name={name} value={value} />
      ))}
      <button
        type="submit"
        disabled={leavingToGateway}
        className="flex w-full items-center justify-center gap-2 rounded-xl px-5 py-3.5 text-body font-bold text-white transition-transform hover:scale-[1.01] disabled:opacity-70 disabled:hover:scale-100"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {leavingToGateway ? (
          <Loader2 size={17} className="animate-spin" />
        ) : (
          <CreditCard size={17} />
        )}
        {leavingToGateway ? 'در حال انتقال به درگاه…' : label}
      </button>
    </form>
  )
}

/** پیامِ «پرداخت آغاز نشد» که سرور در `?error=` برمی‌گرداند؛ یک بار نشان داده و از نشانی برداشته می‌شود */
export function useGatewayError(
  params: URLSearchParams,
  setParams: (next: URLSearchParams) => void,
) {
  const message = params.get('error')
  useEffect(() => {
    if (!message) return
    void alertInfo('پرداخت آغاز نشد.', message)
    const next = new URLSearchParams(params)
    next.delete('error')
    setParams(next)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [message])
}
