import { useState, type ReactNode } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { Navigate, useParams } from 'react-router-dom'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import {
  Clock,
  Loader2,
  Newspaper,
  Paperclip,
  Pencil,
  Plus,
  Save,
  Scale,
  Trash2,
} from 'lucide-react'
import { Card, ListEnd, PageHeader, SectionCards, type SectionCard } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { TextAreaField, TextField } from '@/shared/ui/Field'
import { useDocumentTitle } from '@/shared/hooks'
import { useApiAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAuth } from '@/shared/stores/authStore'
import type { ComplexType } from '@/shared/types'
import {
  ActionButton,
  FileGallery,
  StagedFiles,
  useFileSender,
  type OwnedFile,
} from '../communityParts'
import { RULE_LIMITS, fetchRules, type RuleEntry, type RulesPageData } from './rulesData'
import { WorkingHoursForm } from './WorkingHoursForm'

const NOUN = { rule: 'قانون', post: 'پست' } as const

const TITLE = 'ایجاد آیین‌نامه و مقررات'

/** مسکونی ساعاتِ کاری ندارد */
const HAS_HOURS: Record<ComplexType, boolean> = { commercial: true, residential: false }

/**
 * «ایجاد آیین‌نامه و مقررات»: یک کارت برای هر بخش و هر بخش در صفحه‌ی خودش («جزئیات ۱»، بندِ ۱۱). تجاری: ساعات کاری، قوانین،
 * پست‌ها؛ مسکونی ساعاتِ کاری ندارد. همین ترتیب در تابلوی همه‌ی واحدها هم هست.
 */
export function RulesManagePage() {
  const { section } = useParams()
  const type = useAuth().user?.complex?.type
  const commercial = type !== undefined && HAS_HOURS[type]

  if (section === 'rules') return <EntriesPage kind="rule" />
  if (section === 'posts') return <EntriesPage kind="post" />
  if (section === 'hours' && commercial) return <HoursPage />
  if (section !== undefined) return <Navigate to="/rules/manage" replace />

  return <ManageHome commercial={commercial} />
}

function ManageHome({ commercial }: { commercial: boolean }) {
  useDocumentTitle(TITLE)
  const hours: SectionCard = {
    to: '/rules/manage/hours',
    icon: Clock,
    title: 'ساعات کاری مجتمع',
    text: 'روزها و ساعت‌هایی که مجتمع باز است.',
  }
  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={TITLE}
        text="هر چه اینجا ثبت کنید، بلافاصله برای همه واحدها نمایش داده می‌شود."
        back="/rules"
      />
      <SectionCards
        cards={[
          ...(commercial ? [hours] : []),
          {
            to: '/rules/manage/rules',
            icon: Scale,
            title: 'قوانین',
            text: 'قانون‌های مجتمع، همراه با تصویر، ویدیو یا PDF.',
          },
          {
            to: '/rules/manage/posts',
            icon: Newspaper,
            title: 'پست‌ها',
            text: 'خبر و یادآوری با متن، تصویر، ویدیو یا PDF.',
          },
        ]}
      />
    </div>
  )
}

const useBoard = () =>
  useInfiniteList<RuleEntry, RulesPageData>(
    queryKeys.rules.board(),
    (page, signal) => fetchRules(page, signal),
    (row) => row.id,
  )

function HoursPage() {
  useDocumentTitle('ساعات کاری مجتمع')
  const list = useBoard()

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="ساعات کاری مجتمع"
        text="روزهای کاری را انتخاب کنید و ساعت شروع و پایان را با دکمه‌های بالا و پایین تنظیم کنید."
        back="/rules/manage"
      />
      {list.isLoading && <CardListSkeleton items={2} />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
      {list.first && (
        <Card>
          <WorkingHoursForm key={list.first.hours?.updatedAt ?? 'none'} hours={list.first.hours} />
        </Card>
      )}
    </div>
  )
}

const PAGE = {
  rule: {
    title: 'قوانین',
    text: 'هر قانون یک کارت در تابلوی مجتمع است. برای دیدن متن کامل یا تغییر آن، ویرایش را بزنید.',
    empty: 'هنوز قانونی نوشته نشده است.',
  },
  post: {
    title: 'پست‌ها',
    text: 'پست‌ها با تصویر، ویدیو یا PDF در تابلوی مجتمع ورق می‌خورند. برای دیدن متن کامل یا تغییر آن، ویرایش را بزنید.',
    empty: 'هنوز پستی منتشر نشده است.',
  },
} as const

function EntriesPage({ kind }: { kind: RuleEntry['kind'] }) {
  const copy = PAGE[kind]
  useDocumentTitle(copy.title)
  const client = useQueryClient()
  const [form, setForm] = useState<{ entry: RuleEntry | null } | null>(null)
  const { call } = useApiAction()
  const list = useBoard()
  const entries = kind === 'rule' ? (list.first?.rules ?? []) : list.rows

  const remove = (entry: RuleEntry) =>
    void call(
      `/rules/${entry.id}`,
      { method: 'DELETE' },
      {
        confirm: {
          title: `«${entry.title}» حذف شود؟`,
          text: 'از تابلوی همه واحدها برداشته می‌شود.',
          confirmLabel: 'حذف کن',
          danger: true,
        },
        success: 'حذف شد.',
        invalidate: [queryKeys.rules.all()],
      },
    )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title={copy.title} text={copy.text} back="/rules/manage">
        <button
          type="button"
          onClick={() => setForm({ entry: null })}
          className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-small font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Plus size={15} />
          {`${NOUN[kind]} جدید`}
        </button>
      </PageHeader>
      {list.isLoading && <CardListSkeleton items={3} />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
      {list.first && entries.length === 0 && (
        <Card>
          <EmptyState message={copy.empty} />
        </Card>
      )}
      <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {entries.map((entry) => (
          <li
            key={entry.id}
            className="card-lift flex h-52 flex-col gap-2 rounded-3xl border p-5"
            style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
          >
            <strong
              className="line-clamp-1 text-body"
              title={entry.title}
              style={{ color: 'var(--text-primary)' }}
            >
              {entry.title}
            </strong>
            {/* متنِ کامل این‌جا نمی‌آید، فقط در «ویرایش» */}
            <p
              className="line-clamp-2 flex-1 text-small leading-7"
              style={{ color: 'var(--text-secondary)' }}
            >
              {entry.body}
            </p>
            <p
              className="flex items-center gap-3 text-tiny"
              style={{ color: 'var(--text-tertiary)' }}
            >
              {entry.publishedAt}
              {entry.files.length > 0 && (
                <span className="flex items-center gap-1">
                  <Paperclip size={12} />
                  {`${formatNumber(entry.files.length)} فایل`}
                </span>
              )}
            </p>
            <span className="flex gap-1.5">
              <ActionButton
                label="ویرایش"
                ariaLabel={`ویرایش ${entry.title}`}
                icon={<Pencil size={13} />}
                onClick={() => setForm({ entry })}
              />
              <ActionButton
                label="حذف"
                ariaLabel={`حذف ${entry.title}`}
                danger
                icon={<Trash2 size={13} />}
                onClick={() => remove(entry)}
              />
            </span>
          </li>
        ))}
      </ul>
      {kind === 'post' && list.first && (
        <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
      )}

      {form && (
        <EntryForm
          kind={kind}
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

const schema = z
  .object({
    kind: z.enum(['rule', 'post']),
    title: z.string().trim().min(2, 'عنوان را بنویسید').max(RULE_LIMITS.title),
    body: z
      .string()
      .max(
        RULE_LIMITS.body,
        `متن حداکثر ${formatNumber(RULE_LIMITS.body)} نویسه است؛ کوتاه‌ترش کنید`,
      ),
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
  // فایل‌های ثبت‌شده همین‌جا دیده و حذف می‌شوند، تا فایلِ اشتباه با درستش عوض شود
  const [saved, setSaved] = useState<OwnedFile[]>(entry?.files ?? [])
  const sender = useFileSender()
  const { call } = useApiAction()
  const {
    register,
    control,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { kind, title: entry?.title ?? '', body: entry?.body ?? '' },
  })

  const [title, body] = useWatch({ control, name: ['title', 'body'] })

  const removeSaved = (file: OwnedFile) =>
    void call(
      `/rules/files/${file.id}`,
      { method: 'DELETE' },
      {
        confirm: { title: `«${file.name}» حذف شود؟`, confirmLabel: 'حذف کن', danger: true },
        success: 'فایل حذف شد.',
        invalidate: [queryKeys.rules.all()],
        onDone: () => setSaved((current) => current.filter((item) => item.id !== file.id)),
      },
    )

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
        <Counted used={title.length} max={RULE_LIMITS.title}>
          <TextField
            label="عنوان"
            maxLength={RULE_LIMITS.title}
            error={errors.title?.message}
            {...register('title')}
          />
        </Counted>
        <Counted used={body.length} max={RULE_LIMITS.body}>
          <TextAreaField
            label={kind === 'rule' ? 'متن قانون' : 'متن (اختیاری)'}
            rows={7}
            maxLength={RULE_LIMITS.body}
            error={errors.body?.message}
            {...register('body')}
          />
        </Counted>
        {saved.length > 0 && (
          <section aria-label="فایل‌های ثبت‌شده" className="flex flex-col gap-2">
            <h3 className="text-small font-bold" style={{ color: 'var(--text-secondary)' }}>
              فایل‌های ثبت‌شده
            </h3>
            <FileGallery files={saved} onRemove={removeSaved} />
          </section>
        )}
        <StagedFiles
          files={files}
          onChange={setFiles}
          room={RULE_LIMITS.files - saved.length}
          label={`افزودن تصویر، ویدیو یا PDF (حداکثر ${formatNumber(RULE_LIMITS.files)} فایل)`}
        />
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

/** شمارِ نویسه زیرِ فیلد؛ نزدیکِ سقف رنگ عوض می‌کند. خودِ سقف را `maxLength` و سرور نگه می‌دارند */
function Counted({ used, max, children }: { used: number; max: number; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-1">
      {children}
      <span
        className="self-end text-tiny tabular-nums"
        style={{ color: used >= max * 0.9 ? 'var(--color-danger)' : 'var(--text-tertiary)' }}
      >
        {`${formatNumber(used)} از ${formatNumber(max)} نویسه`}
      </span>
    </div>
  )
}
