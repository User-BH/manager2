import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { useApiAction } from '@/shared/hooks/useAction'
import { useDocumentTitle } from '@/shared/hooks'
import { promptText } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { MonthField, currentPeriod, type BatchCard } from '../billParts'
import { BatchCards } from './BatchCards'

/** «قبوض و شارژ» (۱۶/۸؛ سندِ «مدیر»، مالی ۱): قبض‌های صادرشده‌ی هر ماه، صدور، ویرایش و حذف. */
export function IssuedBillsPage() {
  useDocumentTitle('قبوض و شارژ')
  const [period, setPeriod] = useState(currentPeriod)
  const { call, isBusy } = useApiAction()

  async function remove(batch: BatchCard) {
    const reason = await promptText({
      title: `حذفِ قبض «${batch.name}»`,
      text:
        batch.collected > 0
          ? 'این قبض از صورت‌حسابِ همه‌ی واحدها حذف می‌شود و مبلغ‌های پرداخت‌شده در «بازپرداخت‌های معوق» می‌آید. دلیل را بنویسید.'
          : 'این قبض از صورت‌حسابِ همه‌ی واحدها حذف می‌شود. دلیل را بنویسید.',
      placeholder: 'دلیل حذف',
      confirmLabel: 'حذف قبض',
      required: true,
    })
    if (reason === null) return

    await call(
      `/bill-batches/${batch.id}`,
      { method: 'DELETE', body: { reason } },
      {
        success: 'قبض حذف شد.',
        errorFallback: 'حذف قبض ممکن نشد.',
        invalidate: [queryKeys.bills.all(), queryKeys.payments.all(), queryKeys.dashboard.all()],
      },
    )
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="قبوض و شارژ"
        text="مبلغ کل را بنویسید؛ سهم هر واحد را سامانه از روی اطلاعات واحدها حساب می‌کند."
      >
        <Link
          to="/bills/new"
          className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Plus size={16} />
          صدور قبض
        </Link>
      </PageHeader>

      <Card className="sm:max-w-md">
        <MonthField value={period} onChange={setPeriod} />
      </Card>

      <BatchCards
        period={period}
        actions={(batch) => (
          <>
            <Link
              to={`/bills/${batch.id}/edit`}
              aria-label={`ویرایش ${batch.name}`}
              className="flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-small font-semibold"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
            >
              <Pencil size={13} />
              ویرایش
            </Link>
            <button
              type="button"
              disabled={isBusy}
              onClick={() => void remove(batch)}
              aria-label={`حذف ${batch.name}`}
              className="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-small font-semibold disabled:opacity-60"
              style={{ color: 'var(--color-danger)' }}
            >
              <Trash2 size={13} />
              حذف
            </button>
          </>
        )}
      />
    </div>
  )
}
