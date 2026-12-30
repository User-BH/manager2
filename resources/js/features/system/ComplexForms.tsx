import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { AlertCircle, Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { SelectField, TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'

const complexSchema = z.object({
  name: z.string().min(1, 'نام مجتمع را وارد کنید').max(150, 'نام طولانی است'),
  /*
   * نوعِ مجتمع (R67).
   *
   * ⚠️ اینجا اجباری است هرچند API اختیاری‌اش گرفته: قاعده‌ی سازگاری
   * می‌گوید فیلدِ اجباریِ تازه در API تغییرِ شکننده است، ولی فرمِ ما باید
   * صریح بپرسد — چون تعرفه‌ی اشتراک به همین وابسته است و پیش‌فرضِ خاموش
   * یعنی مجتمعِ تجاری بی‌سروصدا تعرفه‌ی مسکونی بگیرد.
   */
  type: z.enum(['residential', 'commercial']),
  address: z.string().max(255, 'آدرس طولانی است').optional(),
  admin_phone: z
    .string()
    .min(1, 'شماره مدیر را وارد کنید')
    .regex(/^09\d{9}$/, 'شماره موبایل باید به‌فرمت ۰۹xxxxxxxxx باشد'),
})

type ComplexFormValues = z.infer<typeof complexSchema>

export interface InviteResult {
  link: string
  phone: string | null
  expiresAt: string | null
}

export function ComplexForm({
  onSaved,
  onCancel,
}: {
  onSaved: (result: InviteResult) => void
  onCancel: () => void
}) {
  const [formError, setFormError] = useState<string | null>(null)

  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<ComplexFormValues>({
    resolver: zodResolver(complexSchema),
    defaultValues: {
      name: '',
      type: 'residential',
      address: '',
      admin_phone: '',
    },
  })

  async function onSubmit(values: ComplexFormValues) {
    setFormError(null)

    try {
      const result = await api<{
        link: string
        invitation: { phone: string | null; expiresAt: string | null }
      }>('/system/complexes', { method: 'POST', body: values })
      onSaved({
        link: result.link,
        phone: result.invitation.phone,
        expiresAt: result.invitation.expiresAt,
      })
    } catch (err) {
      if (err instanceof ApiError) {
        let handled = false
        for (const [field, messages] of Object.entries(err.errors)) {
          setError(field as keyof ComplexFormValues, { message: messages[0] })
          handled = true
        }
        if (!handled) setFormError(err.message)
      } else {
        setFormError('ارتباط با سرور برقرار نشد.')
      }
    }
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-4">
      {formError && (
        <div
          className="flex items-center gap-2 rounded-xl px-3.5 py-2.5 text-xs"
          style={{
            backgroundColor: 'color-mix(in srgb, var(--color-danger) 12%, transparent)',
            color: 'var(--color-danger)',
          }}
        >
          <AlertCircle size={15} className="shrink-0" />
          {formError}
        </div>
      )}

      <TextField label="نام مجتمع" error={errors.name?.message} {...register('name')} />
      <SelectField
        label="نوع مجتمع"
        error={errors.type?.message}
        options={[
          { value: 'residential', label: 'مسکونی' },
          { value: 'commercial', label: 'تجاری' },
        ]}
        {...register('type')}
      />
      <TextField label="آدرس (اختیاری)" error={errors.address?.message} {...register('address')} />

      <div
        className="mt-1 rounded-xl px-3.5 py-2.5 text-[11px] leading-6"
        style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-tertiary)' }}
      >
        برای شماره‌ی مدیر دعوت ساخته می‌شود؛ حسابی ساخته نمی‌شود. مدیر خودش با لینک دعوت ثبت‌نام
        می‌کند، نام و رمزش را خودش می‌گذارد و با کد پیامکی ثبت‌نام مستقیم مدیر می‌شود.
      </div>

      <TextField
        label="شماره موبایل مدیر"
        dir="ltr"
        inputMode="numeric"
        error={errors.admin_phone?.message}
        {...register('admin_phone')}
      />

      <div className="mt-2 flex items-center gap-2">
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex flex-1 items-center justify-center gap-2 rounded-xl py-3 text-sm font-bold text-white disabled:opacity-70"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
          ساخت مجتمع
        </button>
        <button
          type="button"
          onClick={onCancel}
          className="rounded-xl border px-5 py-3 text-sm font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          انصراف
        </button>
      </div>
    </form>
  )
}

const inviteSchema = complexSchema.pick({ admin_phone: true })

/** دعوتِ مدیرِ اصلی برای مجتمعِ موجود؛ پیوندِ پیشینِ همان شماره از کار می‌افتد */
export function ManagerInviteForm({
  complexId,
  onSaved,
}: {
  complexId: number
  onSaved: (result: InviteResult) => void
}) {
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm({ resolver: zodResolver(inviteSchema), defaultValues: { admin_phone: '' } })

  return (
    <form
      onSubmit={handleSubmit(async ({ admin_phone: phone }) => {
        try {
          const { link, invitation } = await api<{
            link: string
            invitation: { phone: string | null; expiresAt: string | null }
          }>(`/system/complexes/${complexId}/manager-invitation`, {
            method: 'POST',
            body: { phone },
          })
          onSaved({ link, phone: invitation.phone, expiresAt: invitation.expiresAt })
        } catch (err) {
          setError('admin_phone', {
            message: err instanceof ApiError ? err.message : 'ارتباط با سرور برقرار نشد.',
          })
        }
      })}
      className="flex flex-col gap-4"
      noValidate
    >
      <TextField
        label="شماره موبایل مدیر"
        dir="ltr"
        inputMode="numeric"
        error={errors.admin_phone?.message}
        {...register('admin_phone')}
      />
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3 text-sm font-bold text-white disabled:opacity-70"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting && <Loader2 size={16} className="animate-spin" />}
        ساخت دعوت
      </button>
    </form>
  )
}
