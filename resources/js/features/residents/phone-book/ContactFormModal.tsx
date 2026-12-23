import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { toEnglishDigits } from '@/shared/lib/format'

const schema = z.object({
  name: z.string().trim().min(2, 'نام و نام خانوادگی را بنویسید').max(120),
  phone: z
    .string()
    .trim()
    .refine((value) => /^\d{3,15}$/.test(toEnglishDigits(value).replace(/[\s\-()+]/g, '')), {
      message: 'شماره را درست بنویسید (۳ تا ۱۵ رقم)',
    }),
  title: z.string().trim().min(2, 'سمت را بنویسید').max(120),
})

export type ContactValues = z.infer<typeof schema>

/** «اضافه کردن شماره تماس» (۱۶/۶): نام و نام خانوادگی، شماره و سمت. اعضا خودکار می‌آیند و این‌جا نوشته نمی‌شوند. */
export function ContactFormModal({
  contact,
  onClose,
  onSaved,
}: {
  contact: (ContactValues & { id: number }) | null
  onClose: () => void
  onSaved: () => void
}) {
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<ContactValues>({
    resolver: zodResolver(schema),
    defaultValues: contact ?? { name: '', phone: '', title: '' },
  })

  async function onSubmit(values: ContactValues) {
    try {
      const res = await api<{ message: string }>(
        contact ? `/phone-book/contacts/${contact.id}` : '/phone-book/contacts',
        { method: contact ? 'PUT' : 'POST', body: values },
      )
      toastSuccess(res.message)
      onSaved()
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field as keyof ContactValues, { message: messages[0] })
        }
        return
      }
      alertError(error, 'ذخیره‌ی مخاطب ممکن نشد.')
    }
  }

  return (
    <Modal open title={contact ? 'ویرایش شماره' : 'اضافه کردن شماره تماس'} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="نام و نام خانوادگی" error={errors.name?.message} {...register('name')} />
        <TextField
          label="شماره تماس"
          dir="ltr"
          inputMode="tel"
          error={errors.phone?.message}
          {...register('phone')}
        />
        <TextField
          label="سمت"
          placeholder="مثلاً آسانسورچی"
          error={errors.title?.message}
          {...register('title')}
        />
        <div className="mt-1 flex items-center gap-2">
          <button
            type="submit"
            disabled={isSubmitting}
            className="flex flex-1 items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
            ذخیره
          </button>
          <button
            type="button"
            onClick={onClose}
            className="rounded-xl border px-5 py-2.5 text-body font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
          >
            انصراف
          </button>
        </div>
      </form>
    </Modal>
  )
}
