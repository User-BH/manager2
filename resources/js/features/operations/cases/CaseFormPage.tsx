import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Save, Send } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { DocumentPicker } from '@/shared/ui/DocumentPicker'
import { AudienceFields, CheckList, type Audience } from '@/shared/ui/DocumentUi'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { FeatureGate, ManageGate } from '../communityParts'
import { today } from '../operationsParts'
import { CASE_TEXT, uploadCaseFiles, type CaseBox, type CaseOptions } from './caseData'

export const IncidentFormPage = () => <Gate box="incidents" />
export const ComplaintFormPage = () => <Gate box="complaints" />
export const IncidentSendPage = () => <Gate box="incidents" sending />
export const ComplaintSendPage = () => <Gate box="complaints" sending />

function Gate({ box, sending = false }: { box: CaseBox; sending?: boolean }) {
  const page = <FormPage key={`${box}-${String(sending)}`} box={box} sending={sending} />
  return (
    <FeatureGate feature={CASE_TEXT[box].feature} label={CASE_TEXT[box].list}>
      {sending ? <ManageGate permission={box}>{page}</ManageGate> : page}
    </FeatureGate>
  )
}

const schema = z
  .object({
    title: z.string().trim().min(3, 'عنوان را بنویسید').max(150),
    category: z.string().min(1, 'دسته را انتخاب کنید'),
    description: z.string().trim().min(5, 'شرح را بنویسید').max(5000),
    occurred_on: z.string().min(1, 'تاریخ را انتخاب کنید'),
    location: z.string().max(120).optional(),
    severity: z.string(),
    place: z.enum(['common', 'units']),
    related_unit_ids: z.array(z.number()),
    follow: z.enum(['none', 'people']),
    assignee_ids: z.array(z.number()),
    visibility: z.string(),
    unit_ids: z.string().optional(),
    user_ids: z.string().optional(),
  })
  .superRefine((values, ctx) => {
    if (values.place === 'units' && values.related_unit_ids.length === 0)
      ctx.addIssue({
        code: 'custom',
        path: ['related_unit_ids'],
        message: 'حداقل یک واحد انتخاب کنید.',
      })
    if (values.follow === 'people' && values.assignee_ids.length === 0)
      ctx.addIssue({
        code: 'custom',
        path: ['assignee_ids'],
        message: 'حداقل یک مسئول انتخاب کنید.',
      })
  })

type Values = z.infer<typeof schema>

const RECIPIENTS = [
  { value: 'all', label: 'همه‌ی واحدها' },
  { value: 'units', label: 'چند واحد' },
  { value: 'people', label: 'یک یا چند نفر' },
]

/**
 * فرمِ ثبت در صفحه‌ی خودش («جزئیات ۵»، بندِ ۱۰). عضو برای مدیر ثبت می‌کند؛ مدیر (`sending`) برای همه، چند واحد یا چند نفر
 * می‌فرستد و مسئولِ پیگیری هم می‌گذارد. فایل‌ها پس از خودِ مورد می‌روند، پس شکستِ فایل مورد را از دست نمی‌دهد.
 */
function FormPage({ box, sending }: { box: CaseBox; sending: boolean }) {
  const text = CASE_TEXT[box]
  const title = sending ? text.manage : text.create
  useDocumentTitle(title)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.operations.cases(box, { from: 'options', status: '' }),
    queryFn: ({ signal }) => api<{ options: CaseOptions }>(`/${box}?box=mine`, { signal }),
  })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={title}
        text={
          sending
            ? 'برای همه‌ی واحدها، چند واحد یا چند نفر ثبت و همان لحظه فرستاده می‌شود.'
            : 'فقط شما و مدیران این مورد و گفت‌وگویش را می‌بینید.'
        }
        back={sending ? `/${box}/manage` : `/${box}/list`}
      />
      {isLoading && <FormSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data && <CaseForm box={box} sending={sending} options={data.options} />}
    </div>
  )
}

function CaseForm({
  box,
  sending,
  options,
}: {
  box: CaseBox
  sending: boolean
  options: CaseOptions
}) {
  const text = CASE_TEXT[box]
  const navigate = useNavigate()
  const client = useQueryClient()
  const [files, setFiles] = useState<File[]>([])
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
      place: 'common',
      related_unit_ids: [],
      follow: 'none',
      assignee_ids: [],
      visibility: 'all',
    },
  })
  const watched = useWatch({ control }) as Values
  const choose = (name: 'related_unit_ids' | 'assignee_ids') => (ids: number[]) =>
    setValue(name, ids, { shouldValidate: true })

  async function onSubmit(values: Values) {
    const body = {
      title: values.title,
      category: values.category,
      description: values.description,
      occurred_on: values.occurred_on,
      location: values.location,
      severity: values.severity,
      related_unit_ids: values.place === 'units' ? values.related_unit_ids : [],
      ...(sending && {
        assignee_ids: values.follow === 'people' ? values.assignee_ids : [],
        visibility: values.visibility,
        unit_ids: values.visibility === 'units' ? audience.units : [],
        user_ids: values.visibility === 'people' ? audience.people : [],
      }),
    }
    try {
      const res = sending
        ? await api<{ message: string; id: number }>(`/${box}/send`, { method: 'POST', body })
        : await api<{ message: string; id: number }>(`/${box}`, { method: 'POST', body })
      let sent = true
      if (files.length > 0) {
        try {
          await uploadCaseFiles(box, res.id, files)
        } catch (error) {
          sent = false
          alertError(
            error,
            'ثبت شد، ولی فایل‌ها ارسال نشدند؛ از صفحه‌ی همان مورد دوباره بفرستیدشان.',
          )
        }
      }
      if (sent) toastSuccess(res.message)
      void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
      void navigate(sending ? `/${box}/manage` : `/${box}/list`, { replace: true })
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field.split('.')[0] as keyof Values, { message: messages[0] })
        }
        return
      }
      alertError(error, `${text.create} ممکن نشد.`)
    }
  }

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-5" noValidate>
      <Card title="مشخصات">
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
          <SelectField
            label="دسته"
            placeholder="انتخاب کنید…"
            options={options.categories}
            error={errors.category?.message}
            {...register('category')}
          />
          <JalaliDatePicker
            label="تاریخ وقوع"
            value={watched.occurred_on}
            onChange={(iso) => setValue('occurred_on', iso, { shouldValidate: true })}
            error={errors.occurred_on?.message}
            maxToday
          />
          <SelectField
            label="شدت"
            options={options.severities}
            error={errors.severity?.message}
            {...register('severity')}
          />
          <TextField
            label="محل (اختیاری)"
            error={errors.location?.message}
            {...register('location')}
          />
          <SelectField
            label="واحد مرتبط"
            options={[
              { value: 'common', label: 'فضای مشترک' },
              { value: 'units', label: 'واحدهای انتخابی' },
            ]}
            error={errors.place?.message}
            {...register('place')}
          />
          {watched.place === 'units' && (
            <div className="sm:col-span-2">
              <CheckList
                label="واحدهای مرتبط"
                options={options.units}
                value={watched.related_unit_ids}
                onChange={choose('related_unit_ids')}
                error={errors.related_unit_ids?.message}
              />
            </div>
          )}
          <div className="sm:col-span-2">
            <TextAreaField
              label="شرح"
              rows={5}
              error={errors.description?.message}
              {...register('description')}
            />
          </div>
        </div>
      </Card>

      {sending && (
        <Card title="گیرنده و پیگیری">
          <div className="grid gap-4 sm:grid-cols-2">
            <SelectField
              label="گیرنده"
              options={RECIPIENTS}
              error={errors.visibility?.message}
              {...register('visibility')}
            />
            <SelectField
              label="مسئول پیگیری"
              options={[
                { value: 'none', label: 'بدون مسئول' },
                { value: 'people', label: 'انتخاب مسئولین' },
              ]}
              error={errors.follow?.message}
              {...register('follow')}
            />
            {watched.visibility !== 'all' && (
              <div className="sm:col-span-2">
                <AudienceFields
                  scope={watched.visibility}
                  value={audience}
                  onChange={setAudience}
                  error={errors.unit_ids?.message ?? errors.user_ids?.message}
                />
              </div>
            )}
            {watched.follow === 'people' && (
              <div className="sm:col-span-2">
                <CheckList
                  label="مسئولان پیگیری"
                  options={options.people}
                  value={watched.assignee_ids}
                  onChange={choose('assignee_ids')}
                  error={errors.assignee_ids?.message}
                />
              </div>
            )}
          </div>
        </Card>
      )}

      <Card title="پیوست‌ها (اختیاری)">
        <DocumentPicker
          label="پیوست‌ها"
          title="عکس یا فایل را اینجا رها کنید یا انتخاب کنید"
          files={files}
          onChange={setFiles}
        />
      </Card>

      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 self-start rounded-xl px-8 py-3 text-body font-bold text-white disabled:opacity-60 max-sm:w-full"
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
  )
}
