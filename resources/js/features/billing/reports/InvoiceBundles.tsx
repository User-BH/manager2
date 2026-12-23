import { useQuery } from '@tanstack/react-query'
import { FileText, Loader2 } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'

interface Bundle {
  id: number
  title: string
  status: string
  isReady: boolean
  error: string | null
  createdAt: string
  url: string | null
}

/**
 * فاکتورِ همه‌ی واحدها در یک PDF (R28). در صف ساخته می‌شود؛ تا آماده‌شدن هر پنج ثانیه پرسیده می‌شود و بعد لینکِ دانلودش
 * همین‌جا می‌ماند.
 */
export function InvoiceBundles({ period }: { period: string }) {
  const { call, isBusy } = useApiAction()
  const { data } = useQuery({
    queryKey: queryKeys.bills.bundles(),
    queryFn: ({ signal }) => api<{ documents: Bundle[] }>('/documents', { signal }),
    refetchInterval: (query) =>
      query.state.data?.documents.some((bundle) => bundle.status === 'pending') ? 5000 : false,
  })

  return (
    <Card
      className="no-print"
      title="فاکتور همه‌ی واحدها"
      subtitle="همه‌ی فاکتورهای ماه «تا» در یک فایل PDF"
      actions={
        <button
          type="button"
          disabled={isBusy}
          onClick={() =>
            void call(
              '/documents/bills-bundle',
              { method: 'POST', body: { period } },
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
      <ul className="flex flex-col gap-2 text-small" style={{ color: 'var(--text-secondary)' }}>
        {(data?.documents ?? []).slice(0, 5).map((bundle) => (
          <li key={bundle.id} className="flex items-center justify-between gap-3">
            <span>
              {bundle.title} · {bundle.createdAt}
            </span>
            {bundle.url ? (
              <a
                href={bundle.url}
                className="underline"
                style={{ color: 'var(--color-brand-600)' }}
              >
                دانلود
              </a>
            ) : bundle.status === 'pending' ? (
              <Loader2 size={14} className="animate-spin" aria-label="در حال ساخت" />
            ) : (
              <span style={{ color: 'var(--color-danger)' }}>ساخته نشد</span>
            )}
          </li>
        ))}
      </ul>
    </Card>
  )
}
