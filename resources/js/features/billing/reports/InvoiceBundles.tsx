import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Download, FileText, Loader2, Trash2 } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { useApiAction } from '@/shared/hooks/useAction'
import { confirmAction } from '@/shared/lib/alert'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'

interface Bundle {
  id: number
  title: string
  status: string
  isReady: boolean
  count: number | null
  sizeKb: number | null
  error: string | null
  createdAt: string
  url: string | null
}

const SHOWN = 5

/**
 * فاکتورِ همه‌ی واحدها در یک PDF (R28)، برای همان بازه و فیلترِ گزارش. در صف ساخته می‌شود؛ تا آماده‌شدن هر پنج ثانیه پرسیده
 * می‌شود و بعد در تاریخچه می‌ماند. دکمه‌ی دانلود سمتِ راستِ ردیف است تا زیرِ دکمه‌ی شناورِ دستیار نرود.
 */
export function InvoiceBundles({
  filters,
  rangeLabel,
}: {
  filters: Record<string, string>
  rangeLabel: string
}) {
  const [all, setAll] = useState(false)
  const { call, isBusy } = useApiAction()
  const { data } = useQuery({
    queryKey: queryKeys.bills.bundles(),
    queryFn: ({ signal }) => api<{ documents: Bundle[] }>('/documents', { signal }),
    refetchInterval: (query) =>
      query.state.data?.documents.some((bundle) => bundle.status === 'pending') ? 5000 : false,
  })

  const documents = data?.documents ?? []

  async function remove(bundle: Bundle) {
    const sure = await confirmAction({
      title: `حذف «${bundle.title}»`,
      text: 'فقط همین فایل پاک می‌شود و برنمی‌گردد. فاکتورها سر جایشان می‌مانند و هر وقت خواستید دوباره فایل می‌سازید.',
      confirmLabel: 'حذف',
      danger: true,
    })
    if (!sure) return
    await call(
      `/documents/${bundle.id}`,
      { method: 'DELETE' },
      {
        success: 'فایل حذف شد.',
        errorFallback: 'حذف فایل ممکن نشد.',
        invalidate: [queryKeys.bills.bundles()],
      },
    )
  }

  return (
    <Card
      className="no-print"
      title="فاکتور همه‌ی واحدها"
      subtitle={`فاکتور تک‌تک واحدها برای ${rangeLabel}، پشت سر هم در یک فایل آماده‌ی چاپ`}
      actions={
        <button
          type="button"
          disabled={isBusy}
          onClick={() =>
            void call(
              '/documents/bills-bundle',
              { method: 'POST', body: filters },
              {
                success: 'ساخت فایل شروع شد؛ چند لحظه دیگر همین‌جا آماده می‌شود.',
                errorFallback: 'درخواست ساخت فایل ممکن نشد.',
                invalidate: [queryKeys.bills.bundles()],
              },
            )
          }
          className="flex items-center gap-1.5 rounded-xl border px-4 py-2 text-small font-semibold disabled:opacity-60"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          <FileText size={14} />
          ساخت فایل
        </button>
      }
    >
      {documents.length === 0 ? (
        <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
          هنوز فایلی نساخته‌اید. فایل‌هایی که می‌سازید همین‌جا می‌مانند.
        </p>
      ) : (
        <ul aria-label="فایل‌های ساخته‌شده" className="flex flex-col gap-2 text-small">
          {(all ? documents : documents.slice(0, SHOWN)).map((bundle) => (
            <li
              key={bundle.id}
              className="flex flex-wrap items-center gap-3 rounded-xl border p-3"
              style={{ borderColor: 'var(--border-subtle)' }}
            >
              {bundle.url ? (
                <a
                  href={bundle.url}
                  aria-label={`دانلود ${bundle.title}`}
                  className="flex items-center gap-1.5 rounded-xl px-4 py-2 font-bold text-white"
                  style={{ backgroundColor: 'var(--color-brand-500)' }}
                >
                  <Download size={14} />
                  دانلود
                </a>
              ) : bundle.status === 'pending' ? (
                <span
                  className="flex items-center gap-1.5 px-2 py-2"
                  style={{ color: 'var(--text-secondary)' }}
                >
                  <Loader2 size={14} className="animate-spin" />
                  در حال ساخت
                </span>
              ) : (
                <span className="px-2 py-2" style={{ color: 'var(--color-danger)' }}>
                  ساخته نشد
                </span>
              )}
              {bundle.status !== 'pending' && (
                <button
                  type="button"
                  aria-label={`حذف ${bundle.title}`}
                  disabled={isBusy}
                  onClick={() => void remove(bundle)}
                  className="flex items-center gap-1.5 rounded-xl border px-4 py-2 font-bold disabled:opacity-60"
                  style={{ borderColor: 'var(--color-danger)', color: 'var(--color-danger)' }}
                >
                  <Trash2 size={14} />
                  حذف
                </button>
              )}
              <div className="min-w-0">
                <p className="font-semibold" style={{ color: 'var(--text-primary)' }}>
                  {bundle.title}
                </p>
                <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  {[
                    bundle.count && `${formatNumber(bundle.count)} فاکتور`,
                    bundle.sizeKb && `${formatNumber(bundle.sizeKb)} کیلوبایت`,
                    bundle.createdAt,
                  ]
                    .filter(Boolean)
                    .join(' · ')}
                </p>
              </div>
            </li>
          ))}
        </ul>
      )}
      {!all && documents.length > SHOWN && (
        <button
          type="button"
          onClick={() => setAll(true)}
          className="mt-3 text-small font-semibold"
          style={{ color: 'var(--color-brand-600)' }}
        >
          نمایش همه‌ی {formatNumber(documents.length)} فایل
        </button>
      )}
    </Card>
  )
}
