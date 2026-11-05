import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Printer } from 'lucide-react'
import { ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { QrCode } from '@/shared/ui/QrCode'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'

const STEPS = [
  'دوربینِ گوشی را روی این کد بگیرید و پیوند را باز کنید.',
  'با شماره‌ی موبایلِ خودتان در ساکنا ثبت‌نام کنید یا وارد شوید.',
  'درخواستِ عضویت را بفرستید؛ پس از تأییدِ مدیر به مجتمع اضافه می‌شوید.',
]

/**
 * طرحِ چاپیِ QR ِ عمومی (۱۴/۵؛ سندِ مدیر ۸.۵): نامِ مجتمع، متنِ دعوت، QR، راهنمای اسکن و نشانیِ ساکنا. در چاپ فقط همین
 * پوستر می‌ماند؛ رنگ‌هایش ثابت و در `.print-poster` ِ `app.css` است، نه توکنِ تم: پوستر همیشه سیاه روی سفید چاپ می‌شود.
 */
export function JoinQrPrintPage() {
  useDocumentTitle('طرحِ چاپیِ QR')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.joinLink.current(),
    queryFn: ({ signal }) =>
      api<{ link: string | null; complexName: string }>('/join-link', { signal }),
  })

  const site = data?.link ? new URL(data.link).host : window.location.host

  return (
    <div className="flex flex-col gap-4">
      <div className="no-print flex flex-wrap items-center justify-between gap-2">
        <Link
          to="/residents"
          className="flex items-center gap-1 text-small"
          style={{ color: 'var(--color-brand-600)' }}
        >
          <ArrowRight size={14} />
          بازگشت به ساکنین
        </Link>
        {data?.link && (
          <button
            type="button"
            onClick={() => window.print()}
            className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-body font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Printer size={16} />
            چاپ
          </button>
        )}
      </div>

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && !data.link && (
        <p className="text-body" style={{ color: 'var(--text-secondary)' }}>
          ورودِ عمومی با QR خاموش است. نخست از «QR ِ عضویت» در صفحه‌ی ساکنین آن را بسازید.
        </p>
      )}

      {data?.link && (
        <article className="print-poster mx-auto flex w-full max-w-xl flex-col items-center gap-5 rounded-2xl border p-8 text-center">
          <h1 className="text-3xl font-extrabold">{data.complexName}</h1>
          <p className="text-lg font-bold">به سامانه‌ی مجتمعِ ما بپیوندید</p>
          <QrCode value={data.link} label={`QR ِ عضویت در ${data.complexName}`} size={300} />
          <ol className="flex list-inside list-decimal flex-col gap-1.5 text-start text-base">
            {STEPS.map((step) => (
              <li key={step}>{step}</li>
            ))}
          </ol>
          <p className="text-small">
            اسکن به‌تنهایی عضویت نیست؛ عضویت پس از تأییدِ مدیرِ مجتمع فعال می‌شود.
          </p>
          <p dir="ltr" className="text-lg font-bold">
            {site}
          </p>
        </article>
      )}
    </div>
  )
}
