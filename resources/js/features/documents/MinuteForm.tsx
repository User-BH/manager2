import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { FilePicker } from '@/shared/ui/DocumentUi'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { CheckList, today, type Option } from './documentParts'

const schema = z.object({
  title: z.string().trim().min(3, 'عنوان را بنویسید').max(150),
  held_on: z.string().min(1, 'تاریخِ جلسه را انتخاب کنید'),
  location: z.string().max(150).optional(),
  attendees: z.string().max(3000).optional(),
  agenda: z.string().max(3000).optional(),
  summary: z.string().max(3000).optional(),
  body: z.string().trim().min(5, 'متن را بنویسید').max(20000),
  decisions: z.string().max(5000).optional(),
  change_note: z.string().max(500).optional(),
  visibility: z.string(),
  message_poll_id: z.string().optional(),
})

type Values = z.infer<typeof schema>

export interface MinuteDraft {
  id: number
  published: boolean
  visibility: string
  unitIds: number[]
  signerIds: number[]
  messagePollId: number | null
  title: string
  heldOnIso: string
  location: string | null
  attendees: string | null
  agenda: string | null
  summary: string | null
  body: string
  decisions: string | null
}

/** فرمِ صورت‌جلسه: پیش‌نویس همان نسخه را عوض می‌کند و پس از انتشار، نسخه‌ی تازه با دلیل می‌سازد (مدیر ۲۱.۳). */
export function MinuteForm({
  minute,
  onClose,
  onSaved,
}: {
  minute: MinuteDraft | null
  onClose: () => void
  onSaved: (id: number | null) => void
}) {
  const [units, setUnits] = useState<number[]>(minute?.unitIds ?? [])
  const [signers, setSigners] = useState<number[]>(minute?.signerIds ?? [])
  const [file, setFile] = useState<File | null>(null)
  const { data: options } = useQuery({
    queryKey: queryKeys.documents.options('minutes'),
    queryFn: ({ signal }) =>
      api<{ units: Option[]; members: Option[]; polls: Option[] }>('/meeting-minutes/options', {
        signal,
      }),
  })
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
      title: minute?.title ?? '',
      held_on: minute?.heldOnIso ?? today(),
      location: minute?.location ?? '',
      attendees: minute?.attendees ?? '',
      agenda: minute?.agenda ?? '',
      summary: minute?.summary ?? '',
      body: minute?.body ?? '',
      decisions: minute?.decisions ?? '',
      change_note: '',
      visibility: minute?.visibility ?? 'managers',
      message_poll_id: minute?.messagePollId ? String(minute.messagePollId) : '',
    },
  })
  const heldOn = useWatch({ control, name: 'held_on' })
  const visibility = useWatch({ control, name: 'visibility' })

  async function onSubmit(values: Values) {
    const form = new FormData()
    Object.entries(values).forEach(([key, value]) => {
      if (value) form.append(key, value)
    })
    if (visibility === 'units') units.forEach((id) => form.append('unit_ids[]', String(id)))
    signers.forEach((id) => form.append('signer_ids[]', String(id)))
    if (file) form.append('final_file', file)
    try {
      const res = await api<{ message: string; id?: number }>(
        minute ? `/meeting-minutes/${minute.id}` : '/meeting-minutes',
        { method: 'POST', body: form },
      )
      toastSuccess(res.message)
      onSaved(res.id ?? null)
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field as keyof Values, { message: messages[0] })
        }
        return
      }
      alertError(error, 'ذخیره‌ی صورت‌جلسه ممکن نشد.')
    }
  }

  return (
    <Modal open title={minute ? 'ویرایشِ صورت‌جلسه' : 'صورت‌جلسه‌ی تازه'} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
        <JalaliDatePicker
          label="تاریخِ جلسه"
          value={heldOn}
          onChange={(iso) => setValue('held_on', iso, { shouldValidate: true })}
          error={errors.held_on?.message}
        />
        <TextField label="محل یا نوعِ جلسه (اختیاری)" {...register('location')} />
        <TextAreaField label="شرکت‌کنندگان (اختیاری)" rows={2} {...register('attendees')} />
        <TextAreaField label="دستورِ جلسه (اختیاری)" rows={2} {...register('agenda')} />
        <TextAreaField label="خلاصه (اختیاری)" rows={2} {...register('summary')} />
        <TextAreaField
          label="متنِ صورت‌جلسه"
          rows={6}
          error={errors.body?.message}
          {...register('body')}
        />
        <TextAreaField label="تصمیم‌ها (اختیاری)" rows={3} {...register('decisions')} />
        <SelectField
          label="نتیجه‌ی نظرسنجی (اختیاری)"
          placeholder="بی نظرسنجی"
          options={options?.polls ?? []}
          error={errors.message_poll_id?.message}
          {...register('message_poll_id')}
        />
        <SelectField
          label="چه کسانی ببینند"
          options={[
            { value: 'managers', label: 'فقط مدیران و تأییدکنندگان' },
            { value: 'units', label: 'واحدهای مشخص' },
            { value: 'all', label: 'همه‌ی اعضا' },
          ]}
          {...register('visibility')}
        />
        {visibility === 'units' && (
          <CheckList
            label="واحدها"
            options={options?.units ?? []}
            value={units}
            onChange={setUnits}
          />
        )}
        <CheckList
          label="تأییدکنندگان (اختیاری)"
          options={options?.members ?? []}
          value={signers}
          onChange={setSigners}
        />
        <FilePicker file={file} onChange={setFile} label="فایلِ نهایی (اختیاری)" />
        {minute?.published && (
          <TextField
            label="دلیلِ تغییر؛ نسخه‌ی قبلی و تأییدهایش می‌مانند"
            error={errors.change_note?.message}
            {...register('change_note')}
          />
        )}
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره
        </button>
      </form>
    </Modal>
  )
}
