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
  category: z.string().min(1, 'نوع را انتخاب کنید'),
  counterparty: z.string().max(255).optional(),
  unit_id: z.string().optional(),
  starts_on: z.string().min(1, 'تاریخِ شروع را انتخاب کنید'),
  ends_on: z.string().optional(),
  amount: z.string().optional(),
  payment_period: z.string().max(120).optional(),
  escalation_terms: z.string().max(1000).optional(),
  renewal_terms: z.string().max(1000).optional(),
  alert_days: z.string().optional(),
  admin_note: z.string().max(1000).optional(),
  visibility: z.string(),
})

type Values = z.infer<typeof schema>

export interface ContractDraft {
  id: number
  title: string
  category: string
  counterparty: string | null
  unitId: number | null
  partyIds: number[]
  startsOnIso: string
  endsOnIso: string | null
  amount: number | null
  paymentPeriod: string | null
  escalationTerms: string | null
  renewalTerms: string | null
  alertDays: number | null
  adminNote: string | null
  visibility: string
}

/** فرمِ قراردادِ مجتمع برای مدیر (مدیر ۲۲.۲). جایگزینیِ فایل از «نسخه‌ی تازه» است، نه از این فرم. */
export function ContractForm({
  contract,
  onClose,
  onSaved,
}: {
  contract: ContractDraft | null
  onClose: () => void
  onSaved: (id: number | null) => void
}) {
  const [parties, setParties] = useState<number[]>(contract?.partyIds ?? [])
  const [file, setFile] = useState<File | null>(null)
  const { data: options } = useQuery({
    queryKey: queryKeys.documents.options('contracts'),
    queryFn: ({ signal }) =>
      api<{ categories: Option[]; units: Option[]; members: Option[] }>('/contracts/options', {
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
      title: contract?.title ?? '',
      category: contract?.category ?? '',
      counterparty: contract?.counterparty ?? '',
      unit_id: contract?.unitId ? String(contract.unitId) : '',
      starts_on: contract?.startsOnIso ?? today(),
      ends_on: contract?.endsOnIso ?? '',
      amount: contract?.amount != null ? String(contract.amount) : '',
      payment_period: contract?.paymentPeriod ?? '',
      escalation_terms: contract?.escalationTerms ?? '',
      renewal_terms: contract?.renewalTerms ?? '',
      alert_days: contract?.alertDays ? String(contract.alertDays) : '',
      admin_note: contract?.adminNote ?? '',
      visibility: contract?.visibility ?? 'restricted',
    },
  })
  const startsOn = useWatch({ control, name: 'starts_on' })
  const endsOn = useWatch({ control, name: 'ends_on' })

  async function onSubmit(values: Values) {
    const form = new FormData()
    Object.entries(values).forEach(([key, value]) => {
      if (value) form.append(key, value)
    })
    parties.forEach((id) => form.append('party_ids[]', String(id)))
    if (file) form.append('file', file)
    try {
      const res = await api<{ message: string; id?: number }>(
        contract ? `/contracts/${contract.id}` : '/contracts',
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
      alertError(error, 'ذخیره‌ی قرارداد ممکن نشد.')
    }
  }

  return (
    <Modal open title={contract ? 'ویرایشِ قرارداد' : 'قراردادِ تازه'} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
        <SelectField
          label="نوع"
          placeholder="انتخاب کنید…"
          options={options?.categories ?? []}
          error={errors.category?.message}
          {...register('category')}
        />
        <TextField
          label="طرفِ قرارداد، مثلاً نامِ شرکت (اختیاری)"
          error={errors.counterparty?.message}
          {...register('counterparty')}
        />
        <SelectField
          label="واحد (اختیاری)"
          placeholder="قراردادِ کلِ مجتمع"
          options={options?.units ?? []}
          error={errors.unit_id?.message}
          {...register('unit_id')}
        />
        <CheckList
          label="طرف‌های عضوِ مجتمع (اختیاری)"
          options={options?.members ?? []}
          value={parties}
          onChange={setParties}
        />
        <JalaliDatePicker
          label="تاریخِ شروع"
          value={startsOn}
          onChange={(iso) => setValue('starts_on', iso, { shouldValidate: true })}
          error={errors.starts_on?.message}
        />
        <JalaliDatePicker
          label="تاریخِ پایان (اختیاری)"
          value={endsOn ?? ''}
          onChange={(iso) => setValue('ends_on', iso)}
          error={errors.ends_on?.message}
        />
        <TextField
          label="مبلغ یا تعرفه (اختیاری)"
          type="number"
          error={errors.amount?.message}
          {...register('amount')}
        />
        <TextField label="دوره‌ی پرداخت (اختیاری)" {...register('payment_period')} />
        <TextAreaField label="شرایطِ افزایش (اختیاری)" rows={2} {...register('escalation_terms')} />
        <TextAreaField label="شرایطِ تمدید (اختیاری)" rows={2} {...register('renewal_terms')} />
        <TextField
          label="هشدار چند روز پیش از پایان (اختیاری)"
          type="number"
          error={errors.alert_days?.message}
          {...register('alert_days')}
        />
        <TextAreaField label="یادداشتِ مدیر (اختیاری)" rows={2} {...register('admin_note')} />
        <SelectField
          label="چه کسانی ببینند"
          options={[
            { value: 'restricted', label: 'فقط مدیران و طرفین' },
            { value: 'summary', label: 'همه‌ی اعضا، فقط خلاصه' },
            { value: 'full', label: 'همه‌ی اعضا با فایل و مبلغ' },
          ]}
          {...register('visibility')}
        />
        {!contract && <FilePicker file={file} onChange={setFile} label="فایلِ اصلی (اختیاری)" />}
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

const privateSchema = z.object({
  title: z.string().trim().min(3, 'عنوان را بنویسید').max(150),
  unit_id: z.string().min(1, 'واحد را انتخاب کنید'),
  other_party_id: z.string().min(1, 'طرفِ مقابل را انتخاب کنید'),
  starts_on: z.string().min(1, 'تاریخِ شروع را انتخاب کنید'),
  ends_on: z.string().optional(),
  amount: z.string().optional(),
})

type PrivateValues = z.infer<typeof privateSchema>

/** قراردادِ خصوصیِ مالک و مستأجر (واحد ۸۶، ۸۷): فقط شما و طرفِ مقابل می‌بینید، نه مدیر. */
export function PrivateContractForm({
  onClose,
  onSaved,
}: {
  onClose: () => void
  onSaved: (id: number | null) => void
}) {
  const [file, setFile] = useState<File | null>(null)
  const [fileError, setFileError] = useState<string | null>(null)
  const { data: options } = useQuery({
    queryKey: queryKeys.documents.options('private'),
    queryFn: ({ signal }) =>
      api<{ units: { value: number; label: string; others: Option[] }[] }>(
        '/contracts/private-options',
        { signal },
      ),
  })
  const {
    register,
    control,
    setValue,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<PrivateValues>({
    resolver: zodResolver(privateSchema),
    defaultValues: {
      title: '',
      unit_id: '',
      other_party_id: '',
      starts_on: today(),
      ends_on: '',
      amount: '',
    },
  })
  const unitId = useWatch({ control, name: 'unit_id' })
  const startsOn = useWatch({ control, name: 'starts_on' })
  const endsOn = useWatch({ control, name: 'ends_on' })
  const others = options?.units.find((unit) => String(unit.value) === unitId)?.others ?? []

  async function onSubmit(values: PrivateValues) {
    if (!file) {
      setFileError('فایلِ قرارداد را انتخاب کنید.')
      return
    }
    const form = new FormData()
    Object.entries(values).forEach(([key, value]) => {
      if (value) form.append(key, value)
    })
    form.append('file', file)
    try {
      const res = await api<{ message: string; id?: number }>('/contracts/private', {
        method: 'POST',
        body: form,
      })
      toastSuccess(res.message)
      onSaved(res.id ?? null)
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          if (field === 'file') setFileError(messages[0])
          else setError(field as keyof PrivateValues, { message: messages[0] })
        }
        return
      }
      alertError(error, 'ثبتِ قرارداد ممکن نشد.')
    }
  }

  return (
    <Modal open title="قراردادِ خصوصیِ مالک و مستأجر" onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <p className="text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
          این قرارداد را فقط شما و طرفِ مقابل می‌بینید؛ مدیرِ مجتمع هم به آن دسترسی ندارد.
        </p>
        <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
        <SelectField
          label="واحد"
          placeholder="انتخاب کنید…"
          options={options?.units ?? []}
          error={errors.unit_id?.message}
          {...register('unit_id')}
        />
        <SelectField
          label="طرفِ مقابل"
          placeholder="انتخاب کنید…"
          options={others}
          error={errors.other_party_id?.message}
          {...register('other_party_id')}
        />
        <JalaliDatePicker
          label="تاریخِ شروع"
          value={startsOn}
          onChange={(iso) => setValue('starts_on', iso, { shouldValidate: true })}
          error={errors.starts_on?.message}
        />
        <JalaliDatePicker
          label="تاریخِ پایان (اختیاری)"
          value={endsOn ?? ''}
          onChange={(iso) => setValue('ends_on', iso)}
          error={errors.ends_on?.message}
        />
        <TextField
          label="مبلغ (اختیاری)"
          type="number"
          error={errors.amount?.message}
          {...register('amount')}
        />
        <FilePicker
          file={file}
          onChange={(next) => {
            setFile(next)
            setFileError(null)
          }}
          label="فایلِ قرارداد"
        />
        {fileError && (
          <span className="text-small" style={{ color: 'var(--color-danger)' }}>
            {fileError}
          </span>
        )}
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ثبتِ قرارداد
        </button>
      </form>
    </Modal>
  )
}
