import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, Pencil, Plus, Save, Trash2 } from 'lucide-react'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { TextAreaField, TextField } from '@/shared/ui/Field'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import {
  ActionButton,
  FileGallery,
  StagedFiles,
  WeekField,
  useFileRemoval,
  useFileSender,
  type Week,
} from '../communityParts'
import { fetchRules, type RuleEntry, type RulesPageData, type WorkingHours } from './rulesData'

const NOUN = { rule: 'قانون', post: 'پست' } as const

/** «ایجاد آیین‌نامه و مقررات» (۱۶/۱۰): قوانینِ مهم، ساعاتِ کاری و پست‌ها. فقط مدیرِ اصلی؛ همین‌ها تابلوی همه‌ی واحدهاست. */
export function RulesManagePage() {
  useDocumentTitle('ایجاد آیین‌نامه و مقررات')
  const client = useQueryClient()
  const [form, setForm] = useState<{ kind: 'rule' | 'post'; entry: RuleEntry | null } | null>(null)
  const { call } = useApiAction()
  const list = useInfiniteList<RuleEntry, RulesPageData>(
    queryKeys.rules.board(),
    (page, signal) => fetchRules(page, signal),
    (row) => row.id,
  )
  const removeFile = useFileRemoval([queryKeys.rules.all()])

  const section = (kind: 'rule' | 'post', entries: RuleEntry[]) =>
    entries.length === 0 ? (
      <EmptyState message={`هنوز ${NOUN[kind]}ی نوشته نشده است.`} />
    ) : (
      <ul className="flex flex-col gap-3">
        {entries.map((entry) => (
          <li
            key={entry.id}
            className="flex flex-col gap-3 rounded-2xl px-4 py-3.5"
            style={{ backgroundColor: 'var(--surface-sunken)' }}
          >
            <div className="flex flex-wrap items-start justify-between gap-2">
              <div className="min-w-0">
                <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
                  {entry.title}
                </strong>
                <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  {entry.publishedAt}
                </p>
              </div>
              <span className="flex gap-1.5">
                <ActionButton
                  label="ویرایش"
                  ariaLabel={`ویرایش ${entry.title}`}
                  icon={<Pencil size={13} />}
                  onClick={() => setForm({ kind, entry })}
                />
                <ActionButton
                  label="حذف"
                  ariaLabel={`حذف ${entry.title}`}
                  danger
                  icon={<Trash2 size={13} />}
                  onClick={() =>
                    void call(
                      `/rules/${entry.id}`,
                      { method: 'DELETE' },
                      {
                        confirm: {
                          title: `«${entry.title}» حذف شود؟`,
                          text: 'از تابلوی همه‌ی واحدها برداشته می‌شود.',
                          confirmLabel: 'حذف کن',
                          danger: true,
                        },
                        success: 'حذف شد.',
                        invalidate: [queryKeys.rules.all()],
                      },
                    )
                  }
                />
              </span>
            </div>
            {entry.body && (
              <p
                className="whitespace-pre-line text-small leading-7"
                style={{ color: 'var(--text-secondary)' }}
              >
                {entry.body}
              </p>
            )}
            <FileGallery
              files={entry.files}
              onRemove={(file) =>
                removeFile(file, () => api(`/rules/files/${file.id}`, { method: 'DELETE' }))
              }
            />
          </li>
        ))}
      </ul>
    )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="ایجاد آیین‌نامه و مقررات"
        text="هر چه اینجا بنویسید، بلافاصله روی تابلوی همه‌ی واحدها نمایش داده می‌شود."
        back="/rules"
      />
      {list.isLoading && <CardListSkeleton items={3} />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
      {list.first && (
        <>
          <Card
            title="قوانین مهم"
            subtitle="در تابلو به‌صورت بیلبورد نشان داده می‌شوند"
            actions={
              <ActionButton
                label="قانون جدید"
                icon={<Plus size={14} />}
                onClick={() => setForm({ kind: 'rule', entry: null })}
              />
            }
          >
            {section('rule', list.first.rules)}
          </Card>

          <Card title="ساعات کاری مجتمع">
            <HoursForm key={list.first.hours?.updatedAt ?? 'none'} hours={list.first.hours} />
          </Card>

          <Card
            title="پست‌ها"
            subtitle="متن با تصویر، ویدیو و PDF"
            actions={
              <ActionButton
                label="پست جدید"
                icon={<Plus size={14} />}
                onClick={() => setForm({ kind: 'post', entry: null })}
              />
            }
          >
            {section('post', list.rows)}
            <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
          </Card>
        </>
      )}

      {form && (
        <EntryForm
          kind={form.kind}
          entry={form.entry}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null)
            void client.invalidateQueries({ queryKey: queryKeys.rules.all() })
          }}
        />
      )}
    </div>
  )
}

function HoursForm({ hours }: { hours: WorkingHours | null }) {
  const [week, setWeek] = useState<Week>(hours?.week ?? {})
  const [note, setNote] = useState(hours?.note ?? '')
  const { call, isBusy } = useApiAction()
  const invalidate = [queryKeys.rules.all()]

  return (
    <div className="flex flex-col gap-4">
      <WeekField label="روزها و ساعت‌ها" value={week} onChange={setWeek} />
      <TextField
        label="توضیح (اختیاری)"
        value={note}
        maxLength={500}
        onChange={(e) => setNote(e.target.value)}
      />
      <div className="flex flex-wrap gap-2">
        <button
          type="button"
          disabled={isBusy || Object.keys(week).length === 0}
          onClick={() =>
            void call(
              '/rules/hours',
              { method: 'PUT', body: { days: week, note: note || null } },
              { success: 'ساعات کاری ذخیره شد.', invalidate },
            )
          }
          className="flex items-center gap-2 rounded-xl px-5 py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isBusy ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره‌ی ساعات کاری
        </button>
        {hours && (
          <ActionButton
            label="برداشتن از تابلو"
            danger
            onClick={() =>
              void call(
                '/rules/hours',
                { method: 'DELETE' },
                { success: 'ساعات کاری برداشته شد.', invalidate },
              )
            }
          />
        )}
      </div>
    </div>
  )
}

const schema = z
  .object({
    kind: z.enum(['rule', 'post']),
    title: z.string().trim().min(2, 'عنوان را بنویسید').max(150),
    body: z.string().max(10000, 'متن بیش از حد طولانی است'),
  })
  .refine((v) => v.kind === 'post' || v.body.trim() !== '', {
    path: ['body'],
    message: 'متن قانون را بنویسید',
  })

type Values = z.infer<typeof schema>

function EntryForm({
  kind,
  entry,
  onClose,
  onSaved,
}: {
  kind: 'rule' | 'post'
  entry: RuleEntry | null
  onClose: () => void
  onSaved: () => void
}) {
  const [files, setFiles] = useState<File[]>([])
  const sender = useFileSender()
  const {
    register,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { kind, title: entry?.title ?? '', body: entry?.body ?? '' },
  })

  async function onSubmit(values: Values) {
    try {
      const res = await api<{ message: string; id?: number }>(
        entry ? `/rules/${entry.id}` : '/rules',
        { method: entry ? 'PUT' : 'POST', body: values },
      )
      const id = entry?.id ?? res.id
      await sender.send(
        (body, options) => api(`/rules/${id}/files`, { method: 'POST', body, ...options }),
        files,
      )
      toastSuccess(res.message)
      onSaved()
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        for (const [field, messages] of Object.entries(error.errors)) {
          setError(field as keyof Values, { message: messages[0] })
        }
        return
      }
      alertError(error, 'ذخیره ممکن نشد.')
    }
  }

  return (
    <Modal open title={`${entry ? 'ویرایش' : 'ایجاد'} ${NOUN[kind]}`} onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
        <TextAreaField
          label={kind === 'rule' ? 'متن قانون' : 'متن (اختیاری)'}
          rows={7}
          error={errors.body?.message}
          {...register('body')}
        />
        <StagedFiles files={files} onChange={setFiles} />
        {sender.bar}
        <button
          type="submit"
          disabled={isSubmitting}
          className="mt-1 flex items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          {entry ? 'ذخیره‌ی تغییرات' : 'انتشار'}
        </button>
      </form>
    </Modal>
  )
}
