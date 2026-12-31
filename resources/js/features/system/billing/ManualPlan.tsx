import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Gift, Loader2 } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { SelectField } from '@/shared/ui/Field'
import { SearchInput } from '@/shared/ui/SearchInput'
import { useApiAction } from '@/shared/hooks/useAction'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { PanelTable, RowAction } from '../panel/tableParts'
import { useComplexList, type ComplexRow } from '../panel/useComplexList'

export interface Plan {
  id: number
  name: string
  /** خالی یعنی برای هر دو نوع */
  complex_type: 'residential' | 'commercial' | null
  complexTypeLabel: string
  tierLabel: string | null
  unitPriceLabel: string | null
  is_active: boolean
}

const MONTHS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 24, 36]

const schema = z.object({
  plan_id: z.string().min(1, 'پلن را انتخاب کنید'),
  months: z.string().min(1, 'مدت را انتخاب کنید'),
})

type Values = z.infer<typeof schema>

/**
 * «فعال‌سازی دستی پلن برای یک مجتمع» («جزئیات ۷»، بندِ ۱): همه‌ی مجتمع‌ها با جستجو و اسکرول؛ دکمه‌ی هر ردیف پنجره‌ی پلن و مدت را باز می‌کند و
 * پلن همان لحظه فعال می‌شود.
 */
export function ManualPlan({ plans }: { plans: Plan[] }) {
  const [q, setQ] = useState('')
  const [target, setTarget] = useState<ComplexRow | null>(null)
  const list = useComplexList(q)

  return (
    <section aria-label="فعال‌سازی دستی پلن برای یک مجتمع" className="flex flex-col gap-3">
      <div>
        <h2 className="text-[15px] font-bold" style={{ color: 'var(--text-primary)' }}>
          فعال‌سازی دستی پلن برای یک مجتمع
        </h2>
        <p className="mt-0.5 text-xs" style={{ color: 'var(--text-tertiary)' }}>
          بدون پرداخت، برای هدیه؛ در «خریدها» و جمع فروش نمی‌آید.
        </p>
      </div>
      <SearchInput placeholder="نام مجتمع…" onSearch={setQ} />
      <PanelTable
        label="مجتمع‌ها و پلن فعالشان"
        list={list}
        keyOf={(row) => row.id}
        empty={q ? 'مجتمعی با این نام پیدا نشد.' : 'هنوز مجتمعی ثبت نشده است.'}
        columns={[
          { title: 'نام مجتمع', strong: true, cell: (row) => row.name },
          { title: 'نوع', cell: (row) => row.typeLabel },
          {
            title: 'پلن فعال',
            cell: (row) =>
              row.plan
                ? `${row.plan}${row.planEndsAt ? ` تا ${row.planEndsAt}` : ''}`
                : 'پلن فعال ندارد',
          },
        ]}
        actions={(row) => (
          <RowAction
            label="فعال‌سازی دستی پلن"
            name={row.name}
            icon={Gift}
            tone="brand"
            onClick={() => setTarget(row)}
          />
        )}
      />
      <Modal
        open={target !== null}
        title={`فعال‌سازی پلن برای «${target?.name ?? ''}»`}
        onClose={() => setTarget(null)}
      >
        {target && (
          <GrantForm
            key={target.id}
            complex={target}
            plans={plans.filter(
              (plan) => plan.complex_type === null || plan.complex_type === target.type,
            )}
            onDone={() => setTarget(null)}
          />
        )}
      </Modal>
    </section>
  )
}

function GrantForm({
  complex,
  plans,
  onDone,
}: {
  complex: ComplexRow
  plans: Plan[]
  onDone: () => void
}) {
  const { call, isBusy } = useApiAction()
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { plan_id: '', months: '1' },
  })

  const submit = (values: Values) =>
    call(
      '/system/plans/grant',
      {
        method: 'POST',
        body: {
          complex_id: complex.id,
          plan_id: Number(values.plan_id),
          months: Number(values.months),
        },
      },
      {
        success: `پلن برای «${complex.name}» فعال شد.`,
        errorFallback: 'فعال‌سازی پلن ممکن نشد.',
        invalidate: [queryKeys.system.all(), queryKeys.platform.all()],
        onDone,
      },
    )

  return (
    <form onSubmit={(event) => void handleSubmit(submit)(event)} className="flex flex-col gap-4">
      <SelectField
        label="پلن"
        placeholder="انتخاب کنید…"
        options={plans.map((plan) => ({ value: plan.id, label: plan.name }))}
        error={errors.plan_id?.message}
        {...register('plan_id')}
      />
      <SelectField
        label="مدت"
        options={MONTHS.map((month) => ({ value: month, label: `${formatNumber(month)} ماه` }))}
        error={errors.months?.message}
        {...register('months')}
      />
      {complex.plan && (
        <p className="text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
          پلن فعلی این مجتمع {complex.plan} است و همین حالا با پلن تازه جایگزین می‌شود.
        </p>
      )}
      <button
        type="submit"
        disabled={isBusy}
        className="flex items-center justify-center gap-1.5 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isBusy ? <Loader2 size={15} className="animate-spin" /> : <Gift size={15} />}
        فعال‌سازی پلن
      </button>
    </form>
  )
}
