import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2 } from 'lucide-react'
import { z } from 'zod'
import { api, ApiError } from '@/shared/lib/api'
import { confirmAction, toastSuccess } from '@/shared/lib/alert'

/**
 * دسترسی‌های مدیرِ فرعی (مرحلهٔ ۱۴/۱؛ ۱۶/۷) — فقط مدیرِ اصلی. هر دسترسی جدا؛ هیچ‌کدام از دیگری استنباط نمی‌شود. فهرستِ خالی
 * یعنی از مدیریتِ فرعی خارج می‌شود. سرور همان لحظه اعمال می‌کند.
 */
const permissionsSchema = z.object({
  permissions: z.array(z.string().min(1, 'دسترسی نامعتبر')),
})

type PermissionsValues = z.infer<typeof permissionsSchema>

export interface PermissionOption {
  value: string
  label: string
  description: string
}

export function ManagerPermissionsForm({
  managerId,
  managerName,
  current,
  options,
  onSaved,
}: {
  managerId: number
  managerName: string
  current: string[]
  options: PermissionOption[]
  onSaved: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)
  const {
    register,
    handleSubmit,
    setValue,
    formState: { isSubmitting },
  } = useForm<PermissionsValues>({
    resolver: zodResolver(permissionsSchema),
    defaultValues: { permissions: current },
  })

  async function save(permissions: string[]) {
    const leaving = permissions.length === 0
    if (!leaving || current.length > 0) {
      const labels = options.filter((o) => permissions.includes(o.value)).map((o) => o.label)
      const ok = await confirmAction(
        !leaving
          ? {
              title:
                current.length === 0
                  ? `${managerName} مدیر فرعی مجتمع شود؟`
                  : `دسترسی‌های ${managerName} تغییر کند؟`,
              text: `این کارها را انجام می‌دهد: ${labels.join('، ')}.`,
              confirmLabel: current.length === 0 ? 'مدیر فرعی شود' : 'تأیید',
            }
          : {
              title: `${managerName} از مدیریت فرعی خارج شود؟`,
              text: 'همه‌ی دسترسی‌هایش بلافاصله در داشبورد واحد بسته می‌شود.',
              confirmLabel: 'خارج کردن',
              danger: true,
            },
      )
      if (!ok) return
    }

    setFormError(null)
    try {
      const { message } = await api<{ message: string }>(`/managers/${managerId}/permissions`, {
        method: 'PUT',
        body: { permissions },
      })
      toastSuccess(message)
      onSaved()
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : 'ثبت دسترسی‌ها ناموفق بود.')
    }
  }

  return (
    <form
      onSubmit={handleSubmit((values) => save(values.permissions))}
      className="flex flex-col gap-4"
      noValidate
    >
      <fieldset className="flex flex-col gap-2">
        <legend className="mb-3 flex w-full items-center justify-between gap-3 text-small">
          <span style={{ color: 'var(--text-secondary)' }}>
            {managerName} کدام کارها را انجام دهد؟
          </span>
          <button
            type="button"
            onClick={() =>
              setValue(
                'permissions',
                options.map((option) => option.value),
              )
            }
            className="shrink-0 font-bold underline underline-offset-4"
            style={{ color: 'var(--color-brand-600)' }}
          >
            انتخاب همه
          </button>
        </legend>
        {options.map((option) => (
          <label
            key={option.value}
            className="flex cursor-pointer items-start gap-3 rounded-xl border px-3.5 py-2.5 text-small leading-6 has-checked:border-[var(--color-brand-500)]"
            style={{ color: 'var(--text-secondary)' }}
          >
            <input
              type="checkbox"
              value={option.value}
              className="mt-1.5"
              {...register('permissions')}
            />
            <span>
              <b className="block" style={{ color: 'var(--text-primary)' }}>
                {option.label}
              </b>
              {option.description}
            </span>
          </label>
        ))}
      </fieldset>

      {formError && (
        <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
          {formError}
        </p>
      )}

      <div className="flex flex-wrap gap-2">
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex flex-1 items-center justify-center gap-1.5 rounded-xl px-4 py-3 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting && <Loader2 size={15} className="animate-spin" />}
          ثبت دسترسی‌ها
        </button>
        {current.length > 0 && (
          <button
            type="button"
            disabled={isSubmitting}
            onClick={() => void save([])}
            className="rounded-xl border px-4 py-3 text-small font-bold disabled:opacity-60"
            style={{ borderColor: 'var(--border-default)', color: 'var(--color-danger)' }}
          >
            خارج کردن از مدیریت فرعی
          </button>
        )}
      </div>
    </form>
  )
}
