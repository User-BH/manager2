import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Save, Send } from 'lucide-react'
import { AudienceFields, type Audience } from '@/shared/ui/DocumentUi'
import { Modal } from '@/shared/ui/Modal'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { FilePicker, today } from '../operationsParts'
import { CASE_TEXT, type CaseBox, type CaseOptions } from './caseData'

const schema = z.object({
  title: z.string().trim().min(3, 'عنوان را بنویسید').max(150),
  category: z.string().min(1, 'دسته را انتخاب کنید'),
  description: z.string().trim().min(5, 'شرح را بنویسید').max(5000),
  occurred_on: z.string().min(1, 'تاریخ را انتخاب کنید'),
  location: z.string().max(120).optional(),
  severity: z.string(),
  unit_id: z.string().optional(),
  visibility: z.string(),
  unit_ids: z.string().optional(),
  user_ids: z.string().optional(),
})

type Values = z.infer<typeof schema>

const RECIPIENTS = [
  { value: 'all', label: 'همه‌ی واحدها' },
  { value: 'units', label: 'چند واحد' },
  { value: 'people', label: 'یک یا چند نفر' },
]

/**
 * فرمِ ثبت (۱۶/۱۰). عضو برای مدیر ثبت می‌کند؛ مدیر (`sending`) برای همه، چند واحد یا چند نفر می‌فرستد. فایل پس از خودِ مورد
 * می‌رود، پس شکستِ فایل مورد را از دست نمی‌دهد.
 */
export function CaseForm({
  box,
  sending,
  options,
  onClose,
  onSaved,
}: {
  box: CaseBox
  sending: boolean
  options: CaseOptions
  onClose: () => void
  onSaved: (id: number) => void
}) {
  const text = CASE_TEXT[box]
  const [file, setFile] = useState<File | null>(null)
  const [audience, setAudience] = useState<Audience>({ units: [], people: [] })
  const {
    register,
    control,
    setValue,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      title: '',
      category: '',
      description: '',
      occurred_on: today(),
      location: '',
      severity: 'normal',
      unit_id: '',
      visibility: 'all',
    },
  })
  const occurredOn = useWatch({ control, name: 'occurred_on' })
  const visibility = useWatch({ control, name: 'visibility' })

  async function onSubmit(values: Values) {
    const { visibility: scope, ...fields } = values
    const body = {
      ...fields,
      unit_id: values.unit_id ? Number(values.unit_id) : null,
      ...(sending && {
        visibility: scope,
        unit_ids: scope === 'units' ? audience.units : [],
        user_ids: scope === 'people' ? audience.people : [],
      }),
    }
    try {
      const res = sending
        ? await api<{ message: string; id: number }>(`/${box}/send`, { method: 'POST', body })
        : await api<{ message: string; id: number }>(`/${box}`, { method: 'POST', body })
      if (file) await attach(res.id, file)
      toastSuccess(res.message)
      onSaved(res.id)
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field as keyof Values, { message: messages[0] })
        }
        return
      }
      alertError(error, `${text.create} ممکن نشد.`)
    }
  }

  async function attach(id: number, chosen: File) {
    const form = new FormData()
    form.append('attachment', chosen)
    try {
      await api(`/${box}/${id}/attachments`, { method: 'POST', body: form })
    } catch (error) {
      alertError(error, 'خودِ مورد ثبت شد ولی پیوست نرسید؛ از صفحه‌ی همان مورد دوباره بفرستید.')
    }
  }

  return (
    <Modal open title={sending ? text.manage : text.create} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
        <SelectField
          label="دسته"
          placeholder="انتخاب کنید…"
          options={options.categories}
          error={errors.category?.message}
          {...register('category')}
        />
        <TextAreaField
          label="شرح"
          rows={4}
          error={errors.description?.message}
          {...register('description')}
        />
        {sending && (
          <>
            <SelectField
              label="گیرنده"
              options={RECIPIENTS}
              error={errors.visibility?.message}
              {...register('visibility')}
            />
            <AudienceFields
              scope={visibility}
              value={audience}
              onChange={setAudience}
              error={errors.unit_ids?.message ?? errors.user_ids?.message}
            />
          </>
        )}
        <JalaliDatePicker
          label="تاریخِ وقوع"
          value={occurredOn}
          onChange={(iso) => setValue('occurred_on', iso, { shouldValidate: true })}
          error={errors.occurred_on?.message}
          maxToday
        />
        <SelectField
          label="واحدِ مرتبط"
          placeholder="فضای مشترک"
          options={options.units}
          error={errors.unit_id?.message}
          {...register('unit_id')}
        />
        <TextField
          label="محل (اختیاری)"
          error={errors.location?.message}
          {...register('location')}
        />
        <SelectField
          label="شدت"
          options={options.severities}
          error={errors.severity?.message}
          {...register('severity')}
        />
        <FilePicker file={file} onChange={setFile} label="افزودنِ تصویر یا فایل (اختیاری)" />
        {!sending && (
          <p className="text-small leading-6" style={{ color: 'var(--text-tertiary)' }}>
            فقط شما و مدیران این مورد و گفت‌وگویش را می‌بینید.
          </p>
        )}
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? (
            <Loader2 size={15} className="animate-spin" />
          ) : sending ? (
            <Send size={15} />
          ) : (
            <Save size={15} />
          )}
          {sending ? 'ثبت و ارسال' : 'ثبت'}
        </button>
      </form>
    </Modal>
  )
}
