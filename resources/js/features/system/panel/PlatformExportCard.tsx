import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { DatabaseBackup, Download, Loader2 } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { api } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'

interface ExportRow {
  id: number
  status: string
  statusLabel: string
  size: number | null
  checksum: string | null
  files: { file: string; rows: number }[]
  schemaVersion: string | null
  error: string | null
  by: string | null
  createdAt: string | null
  expiresAt: string | null
  canDownload: boolean
}

const COLOR: Record<string, string> = {
  pending: 'sky',
  running: 'sky',
  completed: 'emerald',
  failed: 'rose',
  expired: 'slate',
}

/**
 * خروجیِ کاملِ پلتفرم (۱۴/۹؛ سند ۶۰–۶۲): Export است، نه Backup؛ با Job، manifest و checksum. رمز، توکن، شبا و پیام خصوصی در آن نیست. تا وقتی در حال ساخت است هر ۱۰ ثانیه وضعیت
 * خوانده می‌شود.
 */
export function PlatformExportCard() {
  const client = useQueryClient()
  const [busy, setBusy] = useState(false)
  const { data } = useQuery({
    queryKey: queryKeys.platform.list('exports', 1),
    queryFn: ({ signal }) => api<{ data: ExportRow[] }>('/system/platform-exports', { signal }),
    refetchInterval: (query) =>
      query.state.data?.data.some((row) => ['pending', 'running'].includes(row.status))
        ? 10_000
        : false,
  })

  async function start() {
    setBusy(true)
    try {
      const res = await api<{ message: string }>('/system/platform-exports', { method: 'POST' })
      toastSuccess(res.message)
      void client.invalidateQueries({ queryKey: queryKeys.platform.list('exports', 1) })
    } catch (err) {
      alertError(err, 'شروعِ خروجی ممکن نشد.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card title="خروجیِ کاملِ اطلاعاتِ پلتفرم">
      <div className="flex flex-col gap-3 text-small" style={{ color: 'var(--text-secondary)' }}>
        <p className="leading-6">
          فایل ZIP با CSV ِ هر بخش، فهرستِ ردیف‌ها و checksum. این خروجی برای گزارش و انتقال است و
          Backup ِ قابلِ بازیابی نیست. رمز، توکن، شبا و پیام خصوصی در آن نمی‌آید و فایل هفت روز
          می‌ماند.
        </p>
        <button
          type="button"
          disabled={busy}
          onClick={() => void start()}
          className="flex items-center justify-center gap-2 self-start rounded-xl px-4 py-2 font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {busy ? <Loader2 size={14} className="animate-spin" /> : <DatabaseBackup size={14} />}
          ساختِ خروجی
        </button>
        {data && data.data.length > 0 && (
          <ul aria-label="خروجی‌ها" className="flex flex-col gap-2">
            {data.data.map((row) => (
              <li
                key={row.id}
                className="flex flex-col gap-1 rounded-xl px-3 py-2"
                style={{ backgroundColor: 'var(--surface-sunken)' }}
              >
                <span className="flex flex-wrap items-center gap-2">
                  <ToneBadge label={row.statusLabel} color={COLOR[row.status]} />
                  {[row.createdAt, row.by].filter(Boolean).join(' · ')}
                  {row.canDownload && (
                    <a
                      href={`/api/v1/system/platform-exports/${row.id}/download`}
                      className="flex items-center gap-1 font-semibold"
                      style={{ color: 'var(--color-brand-600)' }}
                    >
                      <Download size={13} />
                      دانلود
                    </a>
                  )}
                </span>
                {row.files.length > 0 && (
                  <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                    {row.files.map((f) => `${f.file}: ${formatNumber(f.rows)}`).join(' · ')}
                  </span>
                )}
                {row.checksum && (
                  <span
                    dir="ltr"
                    className="break-all text-tiny"
                    style={{ color: 'var(--text-tertiary)' }}
                  >
                    SHA-256: {row.checksum}
                  </span>
                )}
                {row.error && <span style={{ color: 'var(--color-danger)' }}>{row.error}</span>}
              </li>
            ))}
          </ul>
        )}
      </div>
    </Card>
  )
}
