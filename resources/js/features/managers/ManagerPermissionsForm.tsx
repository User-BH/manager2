import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { api, ApiError } from '@/shared/lib/api'
import { toastSuccess } from '@/shared/lib/alert'

/**
 * مجوزهای مدیرِ فرعی (مرحلهٔ ۱۴/۱؛ سندِ مدیر ۱۰.۱ تا ۱۰.۴) — فقط مدیرِ اصلی. هر مجوز جدا؛ هیچ‌کدام از دیگری استنباط
 * نمی‌شود. سرور همان لحظه اعمال می‌کند: درخواستِ بعدیِ مدیرِ فرعی با مجوزِ تازه سنجیده می‌شود.
 */
const permissionsSchema = z.object({
  permissions: z.array(z.string().min(1, 'مجوزِ نامعتبر')),
})

type PermissionsValues = z.infer<typeof permissionsSchema>

export interface PermissionOption {
  value: string
  label: string
}

export function ManagerPermissionsForm({
  managerId,
  managerName,
  current,
  options,
  onSaved,
  onCancel,
}: {
  managerId: number
  managerName: string
  current: string[]
  options: PermissionOption[]
  onSaved: () => void
  onCancel: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)
  const {
    register,
    handleSubmit,
    formState: { isSubmitting },
  } = useForm<PermissionsValues>({
    resolver: zodResolver(permissionsSchema),
    defaultValues: { permissions: current },
  })

  async function onSubmit(values: PermissionsValues) {
    setFormError(null)
    try {
      await api(`/managers/${managerId}/permissions`, { method: 'PUT', body: values })
      toastSuccess('مجوزهای مدیر به‌روز شد.')
      onSaved()
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : 'ذخیره‌ی مجوزها ناموفق بود.')
    }
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4" noValidate>
      <p className="text-[13px] leading-6" style={{ color: 'var(--text-secondary)' }}>
        {managerName} فقط به بخش‌هایی دسترسی دارد که این‌جا تیک بخورد. هزینه‌هایی که ثبت می‌کند پس
        از تأییدِ شما در حساب‌ها می‌آید.
      </p>

      <fieldset className="flex flex-col gap-2">
        <legend className="sr-only">مجوزها</legend>
        {options.map((option) => (
          <label
            key={option.value}
            className="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3 py-2.5 text-[13px]"
            style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-primary)' }}
          >
            <input type="checkbox" value={option.value} {...register('permissions')} />
            {option.label}
          </label>
        ))}
      </fieldset>

      {formError && (
        <p role="alert" className="text-sm" style={{ color: 'var(--color-danger)' }}>
          {formError}
        </p>
      )}

      <div className="flex justify-end gap-2">
        <button
          type="button"
          onClick={onCancel}
          className="rounded-xl border px-4 py-2.5 text-[13px]"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
        >
          انصراف
        </button>
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-[13px] font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره‌ی مجوزها
        </button>
      </div>
    </form>
  )
}
