import { useEffect } from 'react'
import { Link, useLocation, useSearchParams } from 'react-router-dom'
import { ArrowRight, CreditCard, History } from 'lucide-react'
import { useQueryClient } from '@tanstack/react-query'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { alertInfo, alertSuccess } from '@/shared/lib/alert'
import { useAuthStore } from '@/shared/stores/authStore'
import { PAYMENT_HISTORY_PATH, PaymentHistory } from '@/shared/ui/plans/PaymentHistory'
import { SubscriptionSettings, type SettingsView } from './SubscriptionSettings'

/**
 * «تنظیماتِ اشتراک» ِ مدیرِ مجتمع (مرحلهٔ ۱۶ · فاز ۳؛ سندِ مدیر، بندِ ۲) و «تاریخچه‌ی پرداخت‌ها».
 *
 * چهار بخشِ سند در `SubscriptionSettings`؛ این صفحه فقط سرصفحه، تاریخچه و پیامِ بازگشت از درگاه را دارد. اشتراک به
 * مجتمع تعلق دارد نه به کاربر، پس هر مدیرِ همان مجتمع همین وضعیت را می‌بیند؛ خرید فقط با مدیرِ اصلی. واحد و سوپر
 * ادمین این صفحه را ندارند — سرور هم رد می‌کند (`SubscriptionPolicy::viewAccount`). صفحه‌ی بلورینِ «نیاز به پلنِ X»
 * با `?view=upgrade` مستقیم به بخشِ «خریدِ پلنِ جدید» می‌آید.
 */
export function AccountPage() {
  const [params, setParams] = useSearchParams()
  const historyView = useLocation().pathname === PAYMENT_HISTORY_PATH
  const queryClient = useQueryClient()
  const refreshUser = useAuthStore((state) => state.refresh)
  const requested = params.get('view')
  const initialView: SettingsView =
    requested === 'renew' || requested === 'units' || requested === 'upgrade' ? requested : 'home'

  useDocumentTitle(historyView ? 'تاریخچه پرداخت‌ها' : 'تنظیمات اشتراک')

  /*
   * بازگشت از درگاه با پارامتر در آدرس اعلام می‌شود (نه با state)، چون
   * مرورگر واقعاً از دامنه‌ی بانک برگشته و هیچ state ری‌اکتی زنده نمانده.
   */
  useEffect(() => {
    const checkout = params.get('checkout')
    if (!checkout) return

    if (checkout === 'success') {
      const tracking = params.get('tracking')
      void alertSuccess(
        params.get('kind') === 'units' ? 'تعداد واحدهای اشتراک به‌روز شد.' : 'اشتراک شما فعال شد.',
        tracking ? `کد رهگیری: ${tracking}` : undefined,
      )
      // وضعیتِ پلن، ظرفیت و قفلِ داشبورد از سرور
      void queryClient.invalidateQueries({ queryKey: queryKeys.subscription.all() })
      void refreshUser()
    } else if (checkout === 'failed') {
      void alertInfo(
        'پرداخت انجام نشد.',
        'مبلغی از حسابتان کم نشده و پلن فعلی‌تان تغییری نکرده است. می‌توانید دوباره تلاش کنید.',
      )
    } else if (checkout === 'unknown') {
      /*
       * 🔴 حالتِ سوم (R59): درگاه پاسخ نداد، پس **نمی‌دانیم** پول کسر شده یا نه. اشتراک در وضعیتِ در-انتظار می‌ماند
       * و `payments:stale` آن را به اپراتور نشان می‌دهد.
       */
      void alertInfo(
        'نتیجه‌ی پرداخت مشخص نشد.',
        'ارتباط با بانک قطع شد و نتیجه‌ی پرداخت هنوز مشخص نیست. ' +
          'فعلاً دوباره پرداخت نکنید؛ اگر مبلغی از حسابتان کم شده باشد، خودمان پیگیری می‌کنیم.',
      )
    } else if (checkout === 'review') {
      if (params.get('kind') === 'units') {
        void alertInfo(
          'پرداخت تأیید شد ولی واحدی افزوده نشد.',
          'قبل از اینکه بانک پرداخت را تأیید کند، دوره‌ی این اشتراک تمام شده بود. ' +
            'دوباره پرداخت نکنید؛ مبلغ این پرداخت در حال بررسی است تا به شما برگردد.',
        )
      } else {
        void alertInfo(
          'پرداخت تأیید شد ولی مجتمع ساخته نشد.',
          'دوباره پرداخت نکنید: اگر حساب‌تان دوباره فعال شود مجتمع خودکار ساخته می‌شود، وگرنه مبلغ بازگردانده می‌شود.',
        )
      }
    } else if (checkout === 'error') {
      void alertInfo('خرید انجام نشد.', params.get('message') ?? undefined)
    }

    const next = new URLSearchParams(params)
    next.delete('checkout')
    next.delete('tracking')
    next.delete('message')
    next.delete('kind')
    setParams(next, { replace: true })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [params])

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <h1
          className="flex items-center gap-2 text-xl font-extrabold"
          style={{ color: 'var(--text-primary)' }}
        >
          {historyView ? (
            <History size={19} style={{ color: 'var(--color-brand-500)' }} />
          ) : (
            <CreditCard size={19} style={{ color: 'var(--color-brand-500)' }} />
          )}
          {historyView ? 'تاریخچه پرداخت‌ها' : 'تنظیمات اشتراک'}
        </h1>
        {historyView ? (
          <Link
            to="/account"
            className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-body font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
          >
            <ArrowRight size={15} />
            بازگشت به تنظیمات اشتراک
          </Link>
        ) : (
          <Link
            to={PAYMENT_HISTORY_PATH}
            className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-body font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
          >
            <History size={15} />
            تاریخچه پرداخت‌ها
          </Link>
        )}
      </header>

      {historyView ? (
        <PaymentHistory />
      ) : (
        // `key`: پیوندِ تازه‌ی `?view=` (صفحه‌ی بلورینِ پلن) همان بخش را از نو باز می‌کند
        <SubscriptionSettings key={initialView} initialView={initialView} />
      )}
    </div>
  )
}
