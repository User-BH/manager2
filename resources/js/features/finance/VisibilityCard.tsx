import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Eye, Loader2, Save } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { SelectField } from '@/shared/ui/Field'
import { api } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import type { Option } from './financeFormParts'

const level = z.enum(['none', 'all', 'owners', 'tenants'])
const schema = z.object({ expenses: level, incomes: level, fund: level })

export type FinanceVisibility = z.infer<typeof schema>

const SECTIONS: { key: keyof FinanceVisibility; label: string }[] = [
  { key: 'expenses', label: 'هزینه‌ها' },
  { key: 'incomes', label: 'درآمدها' },
  { key: 'fund', label: 'موجودیِ صندوق' },
]

/**
 * سیاستِ نمایشِ مالی به ساکنان (۱۴/۳؛ سندِ مدیر ۱۴.۴) — فقط مدیرِ اصلی. مرزِ واقعی سرور است: بخشِ بسته اصلاً در
 * پاسخِ `community-finance` نمی‌آید. ساکن فقط عنوان، نوع، مبلغ و تاریخ را می‌بیند، نه ثبت‌کننده یا شرح.
 */
export function VisibilityCard({
  initial,
  levels,
  onSaved,
}: {
  initial: FinanceVisibility
  levels: Option[]
  onSaved: () => void
}) {
  const {
    register,
    handleSubmit,
    formState: { isSubmitting },
  } = useForm<FinanceVisibility>({ resolver: zodResolver(schema), defaultValues: initial })

  async function onSubmit(values: FinanceVisibility) {
    try {
      await api('/finance/visibility', { method: 'PUT', body: values })
      toastSuccess('سیاستِ نمایش ذخیره شد.')
      onSaved()
    } catch (error) {
      alertError(error, 'ذخیره‌ی سیاستِ نمایش ممکن نشد.')
    }
  }

  return (
    <Card title="نمایش به ساکنان" delay={0.25}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <p
          className="flex items-center gap-1.5 text-small"
          style={{ color: 'var(--text-tertiary)' }}
        >
          <Eye size={13} />
          ساکنان فقط عنوان، نوع، مبلغ و تاریخ را می‌بینند؛ نه ثبت‌کننده و نه شرح.
        </p>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          {SECTIONS.map((section) => (
            <SelectField
              key={section.key}
              label={section.label}
              options={levels}
              {...register(section.key)}
            />
          ))}
        </div>
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex items-center justify-center gap-2 self-start rounded-xl px-4 py-2.5 text-body font-bold text-white disabled:opacity-70"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره
        </button>
      </form>
    </Card>
  )
}
