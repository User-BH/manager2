import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, Navigate } from 'react-router-dom'
import { DatabaseBackup, Download, Loader2 } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { api } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'

interface MyUnitsResponse {
  units?: { id: number; label: string }[]
}

/**
 * «اطلاعات واحد» در منوی واحد (۱۴/۱۱؛ سندِ واحد ۶): تک‌واحدی مستقیم به فرمِ همان واحد می‌رود و چندواحدی انتخاب می‌کند.
 * فهرست از `/dashboard` است؛ همان واحدهای فعلیِ خودِ حساب، و مجوزِ فرم در سرور.
 */
export function MyUnitPage() {
  useDocumentTitle('اطلاعات واحد')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.dashboard.all(),
    queryFn: ({ signal }) => api<MyUnitsResponse>('/dashboard', { signal }),
  })

  if (isLoading) return <CardListSkeleton items={1} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />

  const units = data?.units ?? []
  if (units.length === 1) return <Navigate to={`/units/${units[0].id}/information`} replace />

  return (
    <Card title="اطلاعات واحد">
      {units.length === 0 ? (
        <EmptyState message="واحدی به شما اختصاص نیافته است." hint="با مدیر مجتمع تماس بگیرید." />
      ) : (
        <ul className="flex flex-col gap-2">
          {units.map((unit) => (
            <li key={unit.id}>
              <Link
                to={`/units/${unit.id}/information`}
                className="block rounded-xl px-3 py-2.5 text-sm font-semibold"
                style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
              >
                {unit.label}
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}

interface ExportRow {
  id: number
  status: string
  statusLabel: string
  createdAt: string | null
  expiresAt: string | null
  canDownload: boolean
  sizeLabel: string | null
}

interface ExportsResponse {
  data: ExportRow[]
  keepDays: number
  rowLimit: number
  excluded: string[]
}

const EXPORTS_KEY = [...queryKeys.units.all(), 'exports']

const COLOR: Record<string, string> = {
  pending: 'sky',
  running: 'sky',
  completed: 'emerald',
  failed: 'rose',
  expired: 'slate',
}

const INCLUDED = [
  'مشخصاتِ واحد',
  'صورت‌حساب‌ها و پرداخت‌های خودتان',
  'سابقه‌ی کیف پولِ پیشین',
  'اطلاعیه‌های مجاز',
  'تیکت‌های خودتان',
  'خسارات و حوادثی که برای شما باز است',
  'فهرستِ قراردادها و صورت‌جلساتِ مجاز',
]

/**
 * بسته‌ی خروجیِ اطلاعاتِ واحد (۱۴/۱۱؛ سندِ واحد ۱۱۴–۱۱۹): JSON، CSV و PDF در ZIP با لینکِ زمان‌دار. عمداً راهِ بازگرداندن
 * ندارد: خروجیِ شخصی Backup نیست و تاریخچه‌ی مالی با فایل بازنویسی نمی‌شود.
 */
export function UnitExportPage() {
  useDocumentTitle('خروجی اطلاعات واحد')
  const client = useQueryClient()
  const [busy, setBusy] = useState(false)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: EXPORTS_KEY,
    queryFn: ({ signal }) => api<ExportsResponse>('/unit-exports', { signal }),
    refetchInterval: (query) =>
      query.state.data?.data.some((row) => ['pending', 'running'].includes(row.status))
        ? 5_000
        : false,
  })

  async function start() {
    setBusy(true)
    try {
      const res = await api<{ message: string }>('/unit-exports', { method: 'POST' })
      toastSuccess(res.message)
      void client.invalidateQueries({ queryKey: EXPORTS_KEY })
    } catch (err) {
      alertError(err, 'شروعِ خروجی ممکن نشد.')
    } finally {
      setBusy(false)
    }
  }

  if (isLoading) return <CardListSkeleton items={1} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  return (
    <Card title="خروجی اطلاعات واحد">
      <div
        className="flex flex-col gap-3 text-small leading-6"
        style={{ color: 'var(--text-secondary)' }}
      >
        <p>{`فایل ZIP با JSON، CSV و خلاصه‌ی PDF. لینکِ دانلود ${toPersianDigits(data.keepDays)} روز معتبر است و بعد فایل پاک می‌شود. این فایل Backup نیست و به سامانه برگردانده نمی‌شود.`}</p>
        <p>
          <strong>چه چیزی می‌آید: </strong>
          {INCLUDED.join('، ')}.
        </p>
        <p>
          <strong>چه چیزی نمی‌آید: </strong>
          {data.excluded.join('، ')}.
        </p>
        <p>
          <strong>چه کسی و تا چه حد: </strong>
          {`فقط خودتان و با تأییدِ رمز می‌سازید و دانلود می‌کنید. هر بار یک خروجی ساخته می‌شود، تعدادِ ساخت در ساعت محدود است و هر مجموعه تا ${toPersianDigits(data.rowLimit)} ردیفِ آخر را دارد.`}
        </p>
        <button
          type="button"
          disabled={busy}
          onClick={() => void start()}
          className="flex items-center justify-center gap-2 self-start rounded-xl px-4 py-2 font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {busy ? <Loader2 size={14} className="animate-spin" /> : <DatabaseBackup size={14} />}
          ساختِ خروجی
        </button>
        {data.data.length > 0 && (
          <ul aria-label="خروجی‌ها" className="flex flex-col gap-2">
            {data.data.map((row) => (
              <li
                key={row.id}
                className="flex flex-wrap items-center gap-2 rounded-xl px-3 py-2"
                style={{ backgroundColor: 'var(--surface-sunken)' }}
              >
                <ToneBadge label={row.statusLabel} color={COLOR[row.status]} />
                {row.createdAt}
                {row.sizeLabel && (
                  <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {row.sizeLabel}
                  </span>
                )}
                {row.canDownload && (
                  <a
                    href={`/api/v1/unit-exports/${row.id}/download`}
                    className="flex items-center gap-1 font-semibold"
                    style={{ color: 'var(--color-brand-600)' }}
                  >
                    <Download size={13} />
                    دانلود
                  </a>
                )}
                {row.canDownload && row.expiresAt && (
                  <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {`معتبر تا ${row.expiresAt}`}
                  </span>
                )}
              </li>
            ))}
          </ul>
        )}
      </div>
    </Card>
  )
}
