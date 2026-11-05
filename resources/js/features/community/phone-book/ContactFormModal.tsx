import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { SelectField, TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'

const schema = z.object({
  category: z.string().min(1, 'دسته را انتخاب کنید'),
  name: z.string().trim().min(2, 'نام را بنویسید').max(120),
  phone: z.string().trim().min(3, 'شماره را بنویسید').max(30),
  title: z.string().max(120).optional(),
  hours: z.string().max(60).optional(),
  note: z.string().max(255).optional(),
})

export type ContactValues = z.infer<typeof schema>

/** افزودن یا ویرایشِ مخاطبِ غیرِ عضو (۱۴/۵؛ سندِ مدیر ۷.۲) — اعضا از عضویت می‌آیند و این‌جا نوشته نمی‌شوند. */
export function ContactFormModal({
  contact,
  categories,
  onClose,
  onSaved,
}: {
  contact: (ContactValues & { id: number }) | null
  categories: { value: string; label: string }[]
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
    defaultValues: contact ?? { category: '', name: '', phone: '', title: '', hours: '', note: '' },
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
    <Modal open title={contact ? 'ویرایشِ مخاطب' : 'مخاطبِ تازه'} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <SelectField
          label="دسته"
          placeholder="انتخاب کنید…"
          options={categories}
          error={errors.category?.message}
          {...register('category')}
        />
        <TextField label="نام" error={errors.name?.message} {...register('name')} />
        <TextField
          label="شماره"
          dir="ltr"
          inputMode="tel"
          error={errors.phone?.message}
          {...register('phone')}
        />
        <TextField
          label="سمت یا نوعِ سرویس (اختیاری)"
          error={errors.title?.message}
          {...register('title')}
        />
        <TextField
          label="زمانِ فعالیت یا شیفت (اختیاری)"
          error={errors.hours?.message}
          {...register('hours')}
        />
        <TextField label="توضیح (اختیاری)" error={errors.note?.message} {...register('note')} />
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
