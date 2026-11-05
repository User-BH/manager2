import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, UserPlus, X } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { formatNumber } from '@/shared/lib/format'
import { useAction } from '@/shared/hooks/useAction'
import { alertError, confirmAction, toastError, toastSuccess } from '@/shared/lib/alert'

interface BulkOutcome {
  message: string
  failed: number
  results: { id: number; name: string | null; ok: boolean; message: string | null }[]
}

interface JoinRequest {
  id: number
  name: string | null
  phone: string | null
  createdAt: string | null
}

/**
 * صندوقِ درخواست‌های پیوستن (R21b).
 *
 * ساکنی که شماره‌ی مدیر را وارد کرده اینجا ظاهر می‌شود. مدیر **نام و شماره**
 * را می‌بیند — همان چیزی که برای شناختنش لازم است — و نقشش را هنگام تایید
 * انتخاب می‌کند.
 *
 * وقتی درخواستی نباشد چیزی رندر نمی‌شود، تا صفحه‌ی ساکنین شلوغ نشود.
 *
 * F6 (مرحلهٔ ۹ · فاز ۶): تأیید **واحد** هم می‌خواهد. پیش از این عضوِ بی‌واحد
 * ساخته می‌شد؛ حالا سرور بی واحد رد می‌کند و اینجا پیش از ارسال گفته می‌شود.
 */
export function JoinRequestInbox({ units }: { units: { id: number; unit_number: string }[] }) {
  const { run, pendingKey } = useAction()
  // واحدِ انتخاب‌شده برای هر درخواست
  const [unitFor, setUnitFor] = useState<Record<number, string>>({})
  // عملِ گروهی (۱۴/۵؛ سندِ مدیر ۸.۳): انتخاب، نقشِ هر ردیف، و نتیجه‌ی هر مورد جدا
  const [selected, setSelected] = useState<number[]>([])
  const [roleFor, setRoleFor] = useState<Record<number, 'owner' | 'tenant'>>({})
  const [outcome, setOutcome] = useState<BulkOutcome | null>(null)
  const [bulkBusy, setBulkBusy] = useState(false)
  const queryClient = useQueryClient()

  const { data } = useQuery({
    queryKey: queryKeys.joinRequests.all(),
    queryFn: ({ signal }) => api<{ data: JoinRequest[] }>('/join-requests', { signal }),
  })

  const respond = (id: number, action: 'approve' | 'reject', role?: 'owner' | 'tenant') => {
    const unitId = unitFor[id]
    if (action === 'approve' && !unitId) {
      toastError('برای تأیید، واحدِ این عضو را انتخاب کنید.')
      return
    }

    return run(
      () =>
        api(`/join-requests/${id}/${action}`, {
          method: 'POST',
          body: action === 'approve' ? { role, unit_id: Number(unitId) } : undefined,
        }),
      {
        key: id,
        success: action === 'approve' ? 'کاربر به مجتمع اضافه شد.' : 'درخواست رد شد.',
        invalidate: [queryKeys.joinRequests.all(), queryKeys.residents.all()],
      },
    )
  }

  async function bulk(action: 'approve' | 'reject') {
    if (action === 'approve' && selected.some((id) => !unitFor[id])) {
      toastError('برای تأیید، واحدِ همه‌ی ردیف‌های انتخاب‌شده را مشخص کنید.')
      return
    }
    const ok = await confirmAction({
      title: `${formatNumber(selected.length)} درخواست ${action === 'approve' ? 'تأیید' : 'رد'} شود؟`,
      text: 'نتیجه‌ی هر درخواست جدا گزارش می‌شود.',
      confirmLabel: action === 'approve' ? 'تأیید' : 'رد',
      danger: action === 'reject',
    })
    if (!ok) return

    setBulkBusy(true)
    try {
      const res =
        action === 'approve'
          ? await api<BulkOutcome>('/join-requests/bulk-approve', {
              method: 'POST',
              body: {
                items: selected.map((id) => ({
                  id,
                  role: roleFor[id] ?? 'owner',
                  unit_id: Number(unitFor[id]),
                })),
              },
            })
          : await api<BulkOutcome>('/join-requests/bulk-reject', {
              method: 'POST',
              body: { ids: selected },
            })
      setOutcome(res)
      setSelected([])
      if (res.failed === 0) toastSuccess(res.message)
      void queryClient.invalidateQueries({ queryKey: queryKeys.joinRequests.all() })
      void queryClient.invalidateQueries({ queryKey: queryKeys.residents.all() })
    } catch (error) {
      alertError(error, 'عملِ گروهی انجام نشد.')
    } finally {
      setBulkBusy(false)
    }
  }

  const failures = outcome?.results.filter((row) => !row.ok) ?? []
  const failureReport = outcome && failures.length > 0 && (
    <div
      role="alert"
      className="flex flex-col gap-1 rounded-xl px-3.5 py-3 text-small"
      style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
    >
      <strong>{outcome.message}</strong>
      <ul className="flex flex-col gap-0.5">
        {failures.map((row) => (
          <li key={row.id} style={{ color: 'var(--color-danger)' }}>
            {row.name ?? `درخواست ${formatNumber(row.id)}`}: {row.message}
          </li>
        ))}
      </ul>
    </div>
  )

  if (!data?.data.length) return failureReport || null

  return (
    <section
      className="flex flex-col gap-3 rounded-2xl border p-4"
      style={{ borderColor: 'var(--color-brand-500)', backgroundColor: 'var(--surface-base)' }}
    >
      <p
        className="flex items-center gap-2 text-sm font-bold"
        style={{ color: 'var(--text-primary)' }}
      >
        <UserPlus size={16} style={{ color: 'var(--color-brand-500)' }} />
        درخواست‌های عضویت ({data.data.length})
      </p>
      {/* تفاوتِ دو مسیرِ ورود در رابطِ مدیر (مرحلهٔ ۱۰ · فاز ۵؛ بندِ ۲۵) */}
      <p className="-mt-1 text-xs" style={{ color: 'var(--text-tertiary)' }}>
        از QR ِ عمومی یا شماره‌ی مدیر؛ تا تأییدِ شما عضو نیستند.
      </p>

      {failureReport}

      {selected.length > 0 && (
        <div className="flex flex-wrap items-center gap-2">
          <span className="text-small font-semibold" style={{ color: 'var(--text-secondary)' }}>
            {formatNumber(selected.length)} انتخاب‌شده
          </span>
          <button
            type="button"
            onClick={() => void bulk('approve')}
            disabled={bulkBusy}
            className="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Check size={13} />
            تأییدِ گروهی
          </button>
          <button
            type="button"
            onClick={() => void bulk('reject')}
            disabled={bulkBusy}
            className="flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold disabled:opacity-60"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
          >
            <X size={13} />
            ردِ گروهی
          </button>
        </div>
      )}

      {data.data.map((request) => (
        <div
          key={request.id}
          className="flex flex-wrap items-center justify-between gap-3 rounded-xl px-3.5 py-3"
          style={{ backgroundColor: 'var(--surface-sunken)' }}
        >
          <label className="flex items-center gap-2.5">
            <input
              type="checkbox"
              aria-label={`انتخابِ ${request.name ?? 'متقاضی'}`}
              checked={selected.includes(request.id)}
              onChange={(event) =>
                setSelected((current) =>
                  event.target.checked
                    ? [...current, request.id]
                    : current.filter((id) => id !== request.id),
                )
              }
            />
            <span>
              <span
                className="block text-sm font-semibold"
                style={{ color: 'var(--text-primary)' }}
              >
                {request.name}
              </span>
              <span
                className="mt-0.5 block text-xs tabular-nums"
                style={{ color: 'var(--text-tertiary)' }}
              >
                {request.phone}
              </span>
            </span>
          </label>

          <div className="flex flex-wrap items-center gap-2">
            <select
              aria-label={`واحدِ ${request.name ?? 'متقاضی'}`}
              value={unitFor[request.id] ?? ''}
              onChange={(event) =>
                setUnitFor((current) => ({ ...current, [request.id]: event.target.value }))
              }
              className="field rounded-lg px-2 py-1.5 text-xs"
            >
              <option value="">انتخاب واحد</option>
              {units.map((unit) => (
                <option key={unit.id} value={unit.id}>
                  واحد {unit.unit_number}
                </option>
              ))}
            </select>
            {selected.includes(request.id) && (
              <select
                aria-label={`نقشِ ${request.name ?? 'متقاضی'}`}
                value={roleFor[request.id] ?? 'owner'}
                onChange={(event) =>
                  setRoleFor((current) => ({
                    ...current,
                    [request.id]: event.target.value as 'owner' | 'tenant',
                  }))
                }
                className="field rounded-lg px-2 py-1.5 text-xs"
              >
                <option value="owner">مالک</option>
                <option value="tenant">مستأجر</option>
              </select>
            )}
            <button
              onClick={() => void respond(request.id, 'approve', 'owner')}
              disabled={pendingKey !== null}
              className="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              <Check size={13} />
              تایید به‌عنوان مالک
            </button>
            <button
              onClick={() => void respond(request.id, 'approve', 'tenant')}
              disabled={pendingKey !== null}
              className="rounded-lg border px-3 py-1.5 text-xs font-semibold disabled:opacity-60"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
            >
              تایید به‌عنوان مستاجر
            </button>
            <button
              onClick={() => void respond(request.id, 'reject')}
              disabled={pendingKey !== null}
              className="flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold disabled:opacity-60"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
            >
              <X size={13} />
              رد
            </button>
          </div>
        </div>
      ))}
    </section>
  )
}
