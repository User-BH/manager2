import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Plus } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { useDocumentTitle } from '@/shared/hooks'
import { MonthField, currentPeriod } from '../billParts'
import { BatchActions, BatchCards } from './BatchCards'

/** «قبوض و شارژ» (۱۶/۸؛ سندِ «مدیر»، مالی ۱): قبض‌های صادرشده‌ی هر ماه، صدور، ویرایش و حذف. */
export function IssuedBillsPage() {
  useDocumentTitle('قبوض و شارژ')
  const [period, setPeriod] = useState(currentPeriod)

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
        kind="bill"
        history
        actions={(batch) => (
          <BatchActions batch={batch} edit={`/bills/${batch.id}/edit`} noun="قبض" />
        )}
      />
    </div>
  )
}
