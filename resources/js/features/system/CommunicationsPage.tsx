import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Eye, Loader2, Plus, Send, Trash2 } from 'lucide-react'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import type { PageMeta } from '@/shared/ui/Pager'
import { DateSelects, SearchInput } from '@/shared/ui/SearchInput'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ComplexPicker } from './panel/ComplexPicker'
import { AUDIENCES, needsComplex, type Option } from './platformParts'

interface Notice {
  id: number
  title: string
  body: string
  kindLabel: string
  audienceLabel: string
  publishAt: string
  author: string | null
  seenCount: number
}

interface Notices {
  items: Notice[]
  meta: PageMeta
  kinds: Option[]
}

const ENDPOINT = '/system/platform-announcements'
/** نوعی که خودِ مدیر می‌نویسد (`PlatformAnnouncement::OTHER`) */
const OTHER = 'other'

/**
 * «اطلاعیه‌ها» ِ سوپر ادمین («جزئیات ۷»، بندِ ۵): فرستادنِ اطلاعیه به داشبوردها، و تاریخچه با روز و ماه و سال. حذف، اطلاعیه را از داشبوردِ
 * گیرنده‌ها هم برمی‌دارد.
 */
export function CommunicationsPage() {
  useDocumentTitle('اطلاعیه‌ها')
  const [q, setQ] = useState('')
  const [date, setDate] = useState('')
  const [writing, setWriting] = useState(false)
  const { call, isPending } = useApiAction()
  const invalidate = [queryKeys.platform.all()]
  const list = useInfiniteList<Notice, Notices>(
    queryKeys.platform.list(`notices:${date}:${q}`, 0),
    async (page, signal) => {
      const query = new URLSearchParams({ page: String(page), q, date })
      const { data, ...rest } = await api<Omit<Notices, 'items'> & { data: Notice[] }>(
        `${ENDPOINT}?${query.toString()}`,
        { signal },
      )
      return { items: data, ...rest }
    },
    (row) => row.id,
  )

  const remove = (row: Notice) =>
    call(
      `${ENDPOINT}/${row.id}`,
      { method: 'DELETE' },
      {
        key: row.id,
        success: 'اطلاعیه حذف شد.',
        invalidate,
        confirm: {
          title: `اطلاعیه «${row.title}» حذف شود؟`,
          text: 'از این تاریخچه و از داشبورد همه‌ی گیرنده‌ها برداشته می‌شود و برنمی‌گردد.',
          confirmLabel: 'حذف کن',
          danger: true,
        },
      },
    )

  const clear = () =>
    call(
      ENDPOINT,
      { method: 'DELETE' },
      {
        key: 'clear',
        success: 'تاریخچه‌ی اطلاعیه‌ها پاک شد.',
        invalidate,
        confirm: {
          title: 'کل تاریخچه‌ی اطلاعیه‌ها حذف شود؟',
          text: 'همه‌ی اطلاعیه‌هایی که تا امروز فرستاده‌اید، از این تاریخچه و از داشبورد گیرنده‌ها برداشته می‌شود و برنمی‌گردد.',
          confirmLabel: 'همه را حذف کن',
          danger: true,
        },
      },
    )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="اطلاعیه‌ها"
        text="اطلاعیه با نام «تیم ساکنا» در بخش اطلاعیه‌ها و اعلان‌های داشبورد گیرنده‌ها دیده می‌شود."
      >
        <button
          type="button"
          onClick={() => setWriting(true)}
          className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-body font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Plus size={16} />
          اطلاعیه جدید
        </button>
      </PageHeader>

      <Card
        title="تاریخچه‌ی اطلاعیه‌ها"
        subtitle={list.isLoading ? undefined : `${formatNumber(list.total)} اطلاعیه`}
        actions={
          <button
            type="button"
            disabled={isPending('clear') || (list.total === 0 && !q && !date)}
            onClick={() => void clear()}
            className="flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-small font-bold disabled:opacity-45"
            style={{
              backgroundColor: 'color-mix(in srgb, var(--color-danger) 12%, transparent)',
              color: 'var(--color-danger)',
            }}
          >
            <Trash2 size={15} />
            حذف کل تاریخچه
          </button>
        }
      >
        <div className="mb-4 flex flex-col gap-2 lg:flex-row lg:items-center">
          <SearchInput placeholder="عنوان یا متن اطلاعیه…" onSearch={setQ} />
          <div className="grid grid-cols-3 gap-2 lg:w-[26rem]">
            <DateSelects withDay value={date} onChange={setDate} />
          </div>
        </div>

        {list.isLoading && <CardListSkeleton items={3} />}
        {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
        {!list.isLoading && !list.error && list.rows.length === 0 && (
          <EmptyState
            message={
              q || date ? 'اطلاعیه‌ای با این مشخصات پیدا نشد.' : 'هنوز اطلاعیه‌ای نفرستاده‌اید.'
            }
          />
        )}
        <ul aria-label="اطلاعیه‌های فرستاده‌شده" className="flex flex-col gap-3">
          {list.rows.map((row) => (
            <li
              key={row.id}
              className="flex items-start justify-between gap-3 rounded-2xl border p-4"
              style={{ borderColor: 'var(--border-subtle)' }}
            >
              <div className="flex min-w-0 flex-col gap-1.5 text-small">
                <p className="flex flex-wrap items-center gap-2">
                  <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
                    {row.title}
                  </strong>
                  <ToneBadge label={row.kindLabel} color="sky" />
                </p>
                <p
                  className="whitespace-pre-wrap leading-7"
                  style={{ color: 'var(--text-secondary)' }}
                >
                  {row.body}
                </p>
                <p
                  className="flex flex-wrap items-center gap-x-3 gap-y-1 text-tiny"
                  style={{ color: 'var(--text-tertiary)' }}
                >
                  <span>گیرنده: {row.audienceLabel}</span>
                  <span>{row.publishAt}</span>
                  {row.author && <span>فرستنده: {row.author}</span>}
                  <span className="flex items-center gap-1">
                    <Eye size={12} />
                    {formatNumber(row.seenCount)} نفر دیده‌اند
                  </span>
                </p>
              </div>
              <button
                type="button"
                aria-label={`حذف اطلاعیه ${row.title}`}
                title="حذف"
                disabled={isPending(row.id)}
                onClick={() => void remove(row)}
                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border disabled:opacity-60"
                style={{
                  borderColor: 'color-mix(in srgb, var(--color-danger) 30%, transparent)',
                  color: 'var(--color-danger)',
                }}
              >
                {isPending(row.id) ? (
                  <Loader2 size={16} className="animate-spin" />
                ) : (
                  <Trash2 size={17} />
                )}
              </button>
            </li>
          ))}
        </ul>
        {list.rows.length > 0 && <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />}
      </Card>

      <Modal open={writing} title="اطلاعیه جدید" onClose={() => setWriting(false)}>
        <NoticeForm
          kinds={list.first?.kinds ?? []}
          onSent={() => {
            setWriting(false)
            void list.refetch()
          }}
        />
      </Modal>
    </div>
  )
}

const noticeSchema = z
  .object({
    title: z.string().trim().min(3, 'عنوان را بنویسید').max(150),
    body: z.string().trim().min(5, 'متن را بنویسید').max(5000),
    kind: z.string().min(1, 'نوع را انتخاب کنید'),
    kind_label: z.string().trim().max(60),
    audience: z.string(),
    complex_id: z.string(),
  })
  .superRefine((value, context) => {
    if (value.kind === OTHER && value.kind_label === '') {
      context.addIssue({ code: 'custom', path: ['kind_label'], message: 'نوع را بنویسید' })
    }
    if (needsComplex(value.audience) && value.complex_id === '') {
      context.addIssue({ code: 'custom', path: ['complex_id'], message: 'مجتمع را انتخاب کنید' })
    }
  })

type NoticeValues = z.infer<typeof noticeSchema>

function NoticeForm({ kinds, onSent }: { kinds: Option[]; onSent: () => void }) {
  const {
    register,
    control,
    setError,
    setValue,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<NoticeValues>({
    resolver: zodResolver(noticeSchema),
    defaultValues: {
      title: '',
      body: '',
      kind: 'general',
      kind_label: '',
      audience: 'all',
      complex_id: '',
    },
  })
  const [kind, audience, complexId] = useWatch({
    control,
    name: ['kind', 'audience', 'complex_id'],
  })

  async function submit(values: NoticeValues) {
    try {
      const res = await api<{ message: string }>(ENDPOINT, {
        method: 'POST',
        body: {
          ...values,
          kind_label: values.kind === OTHER ? values.kind_label : null,
          complex_id: needsComplex(values.audience) ? Number(values.complex_id) : null,
        },
      })
      toastSuccess(res.message)
      onSent()
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0) {
        for (const [field, messages] of Object.entries(err.errors)) {
          setError(field as keyof NoticeValues, { message: messages[0] })
        }
        return
      }
      alertError(err, 'ارسال اطلاعیه ممکن نشد.')
    }
  }

  return (
    <form
      noValidate
      onSubmit={(event) => void handleSubmit(submit)(event)}
      className="flex flex-col gap-4"
    >
      <TextField
        label="عنوان"
        maxLength={150}
        error={errors.title?.message}
        {...register('title')}
      />
      <TextAreaField
        label="متن"
        rows={5}
        maxLength={5000}
        error={errors.body?.message}
        {...register('body')}
      />
      <SelectField label="نوع" options={kinds} error={errors.kind?.message} {...register('kind')} />
      {kind === OTHER && (
        <TextField
          label="نوع اطلاعیه را بنویسید"
          maxLength={60}
          error={errors.kind_label?.message}
          {...register('kind_label')}
        />
      )}
      <SelectField
        label="مخاطب"
        options={AUDIENCES}
        error={errors.audience?.message}
        {...register('audience')}
      />
      {needsComplex(audience) && (
        <ComplexPicker
          value={complexId}
          error={errors.complex_id?.message}
          onChange={(id) => setValue('complex_id', id, { shouldValidate: true })}
        />
      )}
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Send size={15} />}
        ارسال اطلاعیه
      </button>
    </form>
  )
}
