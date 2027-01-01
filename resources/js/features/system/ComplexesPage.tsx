import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Eye, PauseCircle, PlayCircle, Trash2 } from 'lucide-react'
import { PageHeader } from '@/shared/ui/Card'
import { FilterSelect, SearchInput } from '@/shared/ui/SearchInput'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { promptText } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { DeletedLink, PanelTable, RowAction, StateMark } from './panel/tableParts'
import { useComplexList, type ComplexRow } from './panel/useComplexList'

/** همان کفِ سرور (`SuspendComplexRequest`)؛ این متن به اعضای مجتمع نشان داده می‌شود */
const MIN_REASON = 5

/**
 * «مجتمع‌ها» («جزئیات ۷»، بندِ ۲): همه‌ی مجتمع‌ها در یک جدول با «تعلیق»، «حذف» و «نمای کلی». تعلیق داشبوردِ همین مجتمع را برای همه‌ی اعضا
 * می‌بندد و مجتمع‌های دیگرشان باز می‌ماند؛ حذف برنمی‌گردد.
 */
export function ComplexesPage() {
  useDocumentTitle('مجتمع‌ها')
  const [params] = useSearchParams()
  const [q, setQ] = useState('')
  // «آمار پلتفرم» و «نمای کلی» با `?status=` به همین فهرست می‌آیند
  const [status, setStatus] = useState(params.get('status') ?? '')
  const list = useComplexList(q, status)
  const { call, isPending } = useApiAction()
  const invalidate = [queryKeys.system.all(), queryKeys.platform.all()]

  async function suspend(row: ComplexRow) {
    const reason = await promptText({
      title: `مجتمع «${row.name}» تعلیق شود؟`,
      text: `داشبورد این مجتمع برای هر ${formatNumber(row.users)} عضوش بسته می‌شود؛ مجتمع‌های دیگر آن‌ها باز می‌ماند. دلیل تعلیق را بنویسید، همین متن به اعضا نشان داده می‌شود.`,
      placeholder: 'دلیل تعلیق',
      confirmLabel: 'تعلیق شود',
      minLength: MIN_REASON,
    })
    if (reason === null) return
    await call(
      `/system/complexes/${row.id}/suspend`,
      { method: 'POST', body: { reason: reason.trim() } },
      { key: `state-${row.id}`, success: 'مجتمع تعلیق شد.', invalidate },
    )
  }

  const activate = (row: ComplexRow) =>
    call(
      `/system/complexes/${row.id}/activate`,
      { method: 'POST' },
      { key: `state-${row.id}`, success: 'مجتمع از تعلیق خارج شد.', invalidate },
    )

  /** حذفِ همیشگی: داشبوردِ مدیران و همه‌ی واحدهای مجتمع همان لحظه بسته می‌شود («جزئیات ۶»، بندِ ۴) */
  async function remove(row: ComplexRow) {
    const typed = await promptText({
      title: `مجتمع «${row.name}» حذف شود؟`,
      text: `داشبورد مدیران و همه‌ی واحدهای این مجتمع (${formatNumber(row.users)} کاربر) بلافاصله حذف می‌شود، اشتراکش از بین می‌رود و برگرداندنی نیست. برای بستن موقت از «تعلیق» استفاده کنید. اگر مطمئن هستید، «حذف» را بنویسید.`,
      placeholder: 'حذف',
      expect: 'حذف',
      confirmLabel: 'مجتمع حذف شود',
    })
    if (typed === null) return
    await call(
      `/system/complexes/${row.id}`,
      { method: 'DELETE' },
      { key: `delete-${row.id}`, success: `مجتمع «${row.name}» حذف شد.`, invalidate },
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="مجتمع‌ها"
        text={list.isLoading ? 'در حال بارگذاری…' : `${formatNumber(list.total)} مجتمع`}
      >
        <DeletedLink to="/system/complexes/deleted" />
      </PageHeader>

      <div className="flex flex-wrap items-center gap-2">
        <SearchInput placeholder="نام مجتمع، نام یا شماره‌ی مدیر…" onSearch={setQ} />
        <FilterSelect
          label="وضعیت"
          all="همه‌ی وضعیت‌ها"
          value={status}
          options={[
            ['active', 'فعال'],
            ['suspended', 'تعلیق‌شده'],
          ]}
          onChange={setStatus}
        />
      </div>

      <PanelTable
        label="مجتمع‌ها"
        list={list}
        keyOf={(row) => row.id}
        empty={q || status ? 'مجتمعی با این مشخصات پیدا نشد.' : 'هنوز مجتمعی ثبت نشده است.'}
        columns={[
          {
            title: 'نام مجتمع',
            strong: true,
            cell: (row) => (
              <>
                {row.name}
                {row.isSuspended && <StateMark label="تعلیق‌شده" />}
                {row.isSuspended && row.suspensionReason && (
                  <span
                    className="mt-0.5 block text-tiny font-normal"
                    style={{ color: 'var(--text-tertiary)' }}
                  >
                    {row.suspensionReason}
                  </span>
                )}
              </>
            ),
          },
          { title: 'نوع', cell: (row) => row.typeLabel },
          { title: 'مدیر', cell: (row) => row.primaryManager ?? 'بدون مدیر' },
          { title: 'واحد', cell: (row) => `${formatNumber(row.units)} واحد` },
        ]}
        actions={(row) => (
          <>
            {row.isSuspended ? (
              <RowAction
                label="خارج کردن از تعلیق"
                name={row.name}
                icon={PlayCircle}
                tone="success"
                busy={isPending(`state-${row.id}`)}
                onClick={() => void activate(row)}
              />
            ) : (
              <RowAction
                label="تعلیق"
                name={row.name}
                icon={PauseCircle}
                busy={isPending(`state-${row.id}`)}
                onClick={() => void suspend(row)}
              />
            )}
            <RowAction
              label="حذف"
              name={row.name}
              icon={Trash2}
              tone="danger"
              busy={isPending(`delete-${row.id}`)}
              onClick={() => void remove(row)}
            />
            <RowAction
              label="نمای کلی"
              name={row.name}
              icon={Eye}
              tone="brand"
              to={`/system/complexes/${row.id}`}
            />
          </>
        )}
      />
    </div>
  )
}
