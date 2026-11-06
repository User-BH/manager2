import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, Plus, Save, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { ErrorState, EmptyState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { Pager, type PageMeta } from '@/shared/ui/Pager'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { AUDIENCES, STATUS_COLOR, askReason, type Option } from './platformParts'

interface Notice {
  id: number
  title: string
  body: string
  kind: string
  kindLabel: string
  audience: string
  complexId: number | null
  audienceLabel: string
  link: string | null
  status: string
  statusLabel: string
  publishAt: string | null
  expiresAt: string | null
  editedAt: string | null
  cancelledAt: string | null
  cancelReason: string | null
  author: string | null
  seenCount: number
}

const noticeSchema = z.object({
  title: z.string().trim().min(3, 'عنوان را بنویسید').max(150),
  body: z.string().trim().min(5, 'متن را بنویسید').max(5000),
  kind: z.string().min(1, 'نوع را انتخاب کنید'),
  audience: z.string(),
  complex_id: z.string().optional(),
  link: z.string().max(200).optional(),
})

type NoticeValues = z.infer<typeof noticeSchema>

function NoticeForm({
  notice,
  kinds,
  complexes,
  onClose,
  onSaved,
}: {
  notice: Notice | null
  kinds: Option[]
  complexes: Option[]
  onClose: () => void
  onSaved: () => void
}) {
  const [count, setCount] = useState<number | null>(null)
  const {
    register,
    control,
    setError,
    getValues,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<NoticeValues>({
    resolver: zodResolver(noticeSchema),
    defaultValues: {
      title: notice?.title ?? '',
      body: notice?.body ?? '',
      kind: notice?.kind ?? 'general',
      audience: notice?.audience ?? 'all',
      complex_id: notice?.complexId ? String(notice.complexId) : '',
      link: notice?.link ?? '',
    },
  })
  const audience = useWatch({ control, name: 'audience' })

  async function preview() {
    const values = getValues()
    try {
      const res = await api<{ count: number }>('/system/platform-announcements/preview', {
        method: 'POST',
        body: { audience: values.audience, complex_id: values.complex_id || null },
      })
      setCount(res.count)
    } catch (err) {
      alertError(err, 'شمارشِ مخاطبان ممکن نشد.')
    }
  }

  async function onSubmit(values: NoticeValues) {
    const payload = {
      ...values,
      complex_id: values.complex_id || null,
      link: values.link || null,
    }
    try {
      const res = await api<{ message: string }>(
        notice ? `/system/platform-announcements/${notice.id}` : '/system/platform-announcements',
        { method: notice ? 'PUT' : 'POST', body: payload },
      )
      toastSuccess(res.message)
      onSaved()
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0) {
        for (const [field, messages] of Object.entries(err.errors)) {
          setError(field as keyof NoticeValues, { message: messages[0] })
        }
        return
      }
      alertError(err, 'ذخیره‌ی اطلاعیه ممکن نشد.')
    }
  }

  return (
    <Modal open title={notice ? 'ویرایشِ اطلاعیه' : 'اطلاعیه‌ی تازه'} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
        <TextAreaField label="متن" rows={5} error={errors.body?.message} {...register('body')} />
        <SelectField
          label="نوع"
          options={kinds}
          error={errors.kind?.message}
          {...register('kind')}
        />
        <SelectField label="مخاطب" options={AUDIENCES} {...register('audience')} />
        {audience === 'complex' && (
          <SelectField
            label="مجتمع"
            placeholder="انتخاب کنید…"
            options={complexes}
            error={errors.complex_id?.message}
            {...register('complex_id')}
          />
        )}
        <TextField
          label="پیوندِ داخلی (اختیاری)، مثلاً /account"
          dir="ltr"
          error={errors.link?.message}
          {...register('link')}
        />
        <button
          type="button"
          onClick={() => void preview()}
          className="rounded-xl border py-2 text-small font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          {count === null ? 'شمارشِ مخاطبان' : `${formatNumber(count)} حسابِ هدف`}
        </button>
        <button
          type="submit"
          disabled={isSubmitting}
          className="flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره
        </button>
      </form>
    </Modal>
  )
}

/** اطلاعیه‌ی رسمیِ تیم ساکنا (سندِ سوپر ادمین ۲۷–۳۰): پیش‌نویس، انتشار، لغو با دلیل. «دیده‌شده» شمارِ خواندنِ واقعی است، نه تحویل. */
export function NoticesPanel() {
  const client = useQueryClient()
  const [page, setPage] = useState(1)
  const [form, setForm] = useState<{ notice: Notice | null } | null>(null)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.platform.list('notices', page),
    queryFn: ({ signal }) =>
      api<{ data: Notice[]; meta: PageMeta; kinds: Option[]; complexes: Option[] }>(
        `/system/platform-announcements?page=${page}`,
        { signal },
      ),
  })
  const refresh = () => void client.invalidateQueries({ queryKey: queryKeys.platform.all() })

  async function act(path: string, body: unknown, fallback: string) {
    try {
      const res = await api<{ message: string }>(path, { method: 'POST', body })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, fallback)
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <button
        type="button"
        onClick={() => setForm({ notice: null })}
        className="flex items-center justify-center gap-1.5 self-start rounded-xl px-4 py-2.5 text-body font-bold text-white"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        <Plus size={16} />
        اطلاعیه‌ی تازه
      </button>
      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}
      {data?.data.length === 0 && <EmptyState message="اطلاعیه‌ای ثبت نشده است." />}
      {data?.data.map((row) => (
        <Card key={row.id} title={row.title}>
          <div
            className="flex flex-col gap-2 text-small"
            style={{ color: 'var(--text-secondary)' }}
          >
            <div className="flex flex-wrap items-center gap-2">
              <ToneBadge label={row.statusLabel} color={STATUS_COLOR[row.status]} />
              <span>
                {[row.kindLabel, row.audienceLabel, row.publishAt, row.author]
                  .filter(Boolean)
                  .join(' · ')}
              </span>
            </div>
            <p className="whitespace-pre-wrap leading-6">{row.body}</p>
            <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
              {formatNumber(row.seenCount)} حساب دیده‌اند
              {row.editedAt && ` · ویرایش: ${row.editedAt}`}
              {row.cancelledAt && ` · لغو: ${row.cancelledAt} (${row.cancelReason})`}
            </p>
            {row.status !== 'cancelled' && (
              <div className="flex flex-wrap gap-2">
                {row.status === 'draft' && (
                  <button
                    type="button"
                    aria-label={`انتشار ${row.title}`}
                    onClick={() =>
                      void act(
                        `/system/platform-announcements/${row.id}/publish`,
                        {},
                        'انتشار ممکن نشد.',
                      )
                    }
                    className="rounded-lg px-3 py-1.5 font-bold text-white"
                    style={{ backgroundColor: 'var(--color-brand-500)' }}
                  >
                    انتشار
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => setForm({ notice: row })}
                  className="rounded-lg border px-3 py-1.5 font-semibold"
                  style={{ borderColor: 'var(--border-default)' }}
                >
                  ویرایش
                </button>
                <button
                  type="button"
                  aria-label={`لغو ${row.title}`}
                  onClick={() => {
                    void askReason('لغوِ اطلاعیه').then((reason) => {
                      if (reason)
                        void act(
                          `/system/platform-announcements/${row.id}/cancel`,
                          { reason },
                          'لغو ممکن نشد.',
                        )
                    })
                  }}
                  className="flex items-center gap-1 rounded-lg border px-3 py-1.5 font-semibold"
                  style={{ borderColor: 'var(--border-default)', color: 'var(--color-danger)' }}
                >
                  <X size={12} />
                  لغو
                </button>
              </div>
            )}
          </div>
        </Card>
      ))}
      {data && <Pager meta={data.meta} onChange={setPage} noun="اطلاعیه" />}
      {form && data && (
        <NoticeForm
          notice={form.notice}
          kinds={data.kinds}
          complexes={data.complexes}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null)
            refresh()
          }}
        />
      )}
    </div>
  )
}
