import { Suspense, lazy, useState, useSyncExternalStore } from 'react'
import { CheckCircle2, Download, Loader2 } from 'lucide-react'
import { installGuide, installedOnDevice, runningInstalled } from './installState'
import {
  canOfferInstall,
  installSnapshot,
  promptInstall,
  subscribeInstall,
  waitForOffer,
} from './installEvent'
import type { InstallHelpKind } from './InstallHelp'

const InstallHelp = lazy(() => import('./InstallHelp'))

/**
 * دکمه‌ی نصبِ اپلیکیشن در Hero ِ صفحه‌ی اصلی (مرحلهٔ ۱۳ · فاز ۲؛ ایرادات ۱۱، بخشِ ۱).
 *
 * رفتار از قابلیتِ **واقعیِ** همین مرورگر می‌آید، نه از ظاهرِ دکمه:
 *
 *   - **از قبل نصب است** («جزئیات ۸»، بندِ ۲): پیامِ «از قبل نصب است»، بی دانلودِ دوباره.
 *   - **کرومیوم با رویدادِ نصب** (`beforeinstallprompt`، انباره‌ی مشترکِ `installEvent.ts`): کلیک همان لحظه پنجره‌ی نصبِ
 *     مرورگر را باز می‌کند — تأییدِ آن یک پنجره را هیچ سایتی نمی‌تواند رد کند. اگر پیشنهادِ مرورگر هنوز نرسیده باشد، دکمه
 *     «در حال آماده‌سازی» می‌شود و با رسیدنش پنجره خودش باز می‌شود؛ کلیکِ دوم لازم نیست. «نصب» ِ کاربر فقط «در انتظارِ مرورگر» است؛ «نصب شد» فقط با `appinstalled` ِ خودِ مرورگر.
 *     انصراف یعنی همان دکمه با جمله‌ی «نصب انجام نشد» — هیچ ادعای نصبی.
 *   - **iOS، سافاریِ مک، فایرفاکسِ اندروید** (رویداد ندارند، نصب از منوی خودشان): کلیک راهنمای مشروطِ همان مرورگر را باز
 *     می‌کند.
 *   - **بی رویداد و بی راهنما** (کرومیوم پیش از پیشنهاد، فایرفاکسِ دسکتاپ، مرورگرِ درون‌برنامه‌ای): کلیک می‌گوید چرا نصبِ
 *     مستقیم نیست و راهِ دیگر چیست — نه پنجره‌ی ساختگی.
 *   - **داخلِ اپِ نصب‌شده** (`display-mode`/`navigator.standalone`): دکمه نیست.
 *
 * مستقل از کارتِ شناور: «نه، ممنون» ِ آن کارت و فاصله‌ی تکرارش این دکمه را پنهان نمی‌کند — این‌جا خودِ کاربر درخواست
 * می‌کند. هر دو یک رویداد را دو بار مصرف نمی‌کنند (همان انباره). رفتارِ Service Worker و به‌روزرسانی دست نمی‌خورد: این
 * دکمه SW ثبت نمی‌کند.
 */
export function HeroInstallButton() {
  const { event, installed } = useSyncExternalStore(subscribeInstall, installSnapshot)
  // یک بار، هنگامِ سوارشدن: داخلِ اپ اصلاً دکمه‌ای نیست
  const [inApp] = useState(runningInstalled)
  const [help, setHelp] = useState<InstallHelpKind | null>(null)
  const [step, setStep] = useState<'preparing' | 'installing' | null>(null)

  if (inApp) return null

  async function open() {
    const outcome = await promptInstall()
    setStep(outcome === 'accepted' ? 'installing' : null)
    if (outcome === 'dismissed') setHelp('dismissed')
  }

  async function onClick() {
    if (step === 'preparing') return
    setHelp(null)
    // ⚠️ بی هیچ `await` پیش از این: ژستِ کاربر همین کلیک است
    if (event) return open()
    // دوباره زدن، پیامِ باز را می‌بندد
    if (help) return

    setStep('preparing')
    if (await installedOnDevice()) {
      setStep(null)
      setHelp('installed')
      return
    }
    const guide = installGuide()
    if (!guide && canOfferInstall() && (await waitForOffer())) return open()
    setStep(null)
    setHelp(guide ?? 'unavailable')
  }

  // پیشنهادِ تازه‌ی مرورگر یعنی نصب نیست و همین حالا می‌شود؛ پیامِ پیش از آن کهنه است
  const shownHelp = event && help !== 'dismissed' ? null : help

  return (
    <>
      <button
        type="button"
        onClick={() => void onClick()}
        disabled={installed}
        aria-expanded={shownHelp !== null}
        aria-controls={shownHelp ? 'hero-install-help' : undefined}
        data-testid="hero-install"
        className="flex items-center gap-2 rounded-2xl px-5 py-3.5 text-sm font-semibold transition-colors hover:bg-(--surface-sunken) disabled:hover:bg-transparent"
        style={{ color: installed ? 'var(--state-success)' : 'var(--color-brand-600)' }}
      >
        {installed ? (
          <CheckCircle2 size={18} />
        ) : step ? (
          <Loader2 size={18} className="animate-spin" />
        ) : (
          <Download size={18} />
        )}
        <span aria-live="polite">
          {installed
            ? 'اپلیکیشن نصب شد'
            : step === 'preparing'
              ? 'در حال آماده‌سازی نصب…'
              : step === 'installing'
                ? 'در حال نصب…'
                : 'نصب اپلیکیشن'}
        </span>
      </button>

      {shownHelp && (
        <Suspense fallback={null}>
          <InstallHelp kind={shownHelp} onClose={() => setHelp(null)} />
        </Suspense>
      )}
    </>
  )
}
