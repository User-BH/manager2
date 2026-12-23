import { useCallback, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, History, Pencil, Phone, Plus, RotateCcw, Trash2 } from 'lucide-react'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { SearchInput } from '@/shared/ui/SearchInput'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { Pager } from '@/shared/ui/Pager'
import { UserAvatar } from '@/shared/ui/UserAvatar'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api } from '@/shared/lib/api'
import { copyText } from '@/shared/lib/clipboard'
import { toPersianDigits } from '@/shared/lib/format'
import { toastError, toastSuccess } from '@/shared/lib/alert'
import { useDocumentTitle } from '@/shared/hooks'
import { useAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { ContactFormModal, type ContactValues } from './ContactFormModal'

interface Entry {
  key: string
  source: 'member' | 'contact' | 'guard' | 'service'
  id: number
  name: string
  phone: string | null
  role: string
  avatarUrl: string | null
  canEdit: boolean
}

interface HistoryEntry {
  key: string
  id: number
  name: string
  phone: string | null
  categoryLabel: string
  units: string[]
  statusLabel: string
  endedAt: string | null
  canReactivate: boolean
}

interface PageMeta {
  currentPage: number
  lastPage: number
  total: number
}

interface Book {
  items: Entry[]
  meta: PageMeta
  manages: boolean
}

/**
 * «دفترچه تلفن» (مرحلهٔ ۱۶ · فاز ۶): یک جدولِ خودکار با ردیف‌های یک‌درمیان رنگی، جست‌وجو و ادامه‌ی خودکار. مدیر همه را می‌بیند و
 * واحد فقط آن‌چه سندش گفته؛ مرز در سرور است. شماره‌ای که واحد اضافه می‌کند فقط برای خودش است.
 */
export function PhoneBookPage() {
  useDocumentTitle('دفترچه تلفن')
  const queryClient = useQueryClient()
  const { run, pendingKey } = useAction()
  const [search, setSearch] = useState('')
  const [showingHistory, setShowingHistory] = useState(false)
  const [form, setForm] = useState<{ contact: (ContactValues & { id: number }) | null } | null>(
    null,
  )

  const { sentinel, ...list } = useInfiniteList<Entry, Book>(
    queryKeys.phoneBook.list(search),
    (page, signal) =>
      api<Book>(`/phone-book?page=${page}&q=${encodeURIComponent(search)}`, { signal }),
    (entry) => entry.key,
  )
  const manages = list.first?.manages ?? false
  const handleSearch = useCallback((value: string) => setSearch(value), [])

  const remove = (entry: Entry) =>
    run(() => api(`/phone-book/contacts/${entry.id}/deactivate`, { method: 'POST' }), {
      key: entry.key,
      confirm: {
        title: `شماره‌ی «${entry.name}» حذف شود؟`,
        text: manages ? 'از جدول می‌رود و در «شماره‌های پیشین» می‌ماند.' : undefined,
        confirmLabel: 'حذف',
        danger: true,
      },
      success: 'شماره حذف شد.',
      invalidate: [queryKeys.phoneBook.all()],
    })

  const copy = (phone: string) =>
    void copyText(phone).then((ok) =>
      ok ? toastSuccess('شماره کپی شد.') : toastError('کپی ممکن نشد؛ شماره را دستی بردارید.'),
    )

  return (
    <div className="flex flex-col gap-5">
      {/* سند: «در گوشه راست بالا بخشی با عنوان اضافه کردن شماره تماس» */}
      <div>
        <button
          type="button"
          onClick={() => setForm({ contact: null })}
          className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-body font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <Plus size={16} />
          اضافه کردن شماره تماس
        </button>
      </div>
      <PageHeader
        title="دفترچه تلفن"
        text={
          manages
            ? 'واحدها، سرویس‌ها و نگهبان‌ها خودکار این‌جا هستند.'
            : 'مدیران، طرف دیگر واحد شما، سرویس‌ها و نگهبان‌ها. شماره‌ای که اضافه می‌کنید را فقط خودتان می‌بینید.'
        }
      >
        <SearchInput onSearch={handleSearch} placeholder="نام، شماره یا سمت…" />
        {manages && (
          <button
            type="button"
            onClick={() => setShowingHistory(true)}
            className="flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
          >
            <History size={15} />
            شماره‌های پیشین
          </button>
        )}
      </PageHeader>

      {list.isLoading && <TableSkeleton />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}

      {!list.isLoading && !list.error && (
        <Card>
          {list.rows.length === 0 ? (
            <EmptyState
              message={search ? 'شماره‌ای با این جست‌وجو نیست.' : 'هنوز شماره‌ای نیست.'}
            />
          ) : (
            <table className="w-full text-start text-small">
              <thead className="max-sm:sr-only">
                <tr style={{ color: 'var(--text-tertiary)' }}>
                  <th className="px-3 pb-3 text-start font-medium">نام و نام خانوادگی</th>
                  <th className="px-3 pb-3 text-start font-medium">سمت</th>
                  <th className="px-3 pb-3 text-end font-medium">شماره</th>
                </tr>
              </thead>
              <tbody>
                {list.rows.map((entry) => (
                  <tr
                    key={entry.key}
                    className="odd:bg-[var(--surface-sunken)] max-sm:flex max-sm:flex-wrap max-sm:items-center max-sm:gap-x-3 max-sm:rounded-2xl max-sm:p-3"
                  >
                    <td className="rounded-s-xl max-sm:w-full sm:px-3 sm:py-2.5">
                      <span
                        className="flex items-center gap-3 text-body font-bold"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        <UserAvatar name={entry.name} url={entry.avatarUrl} size={34} />
                        {entry.name}
                      </span>
                    </td>
                    <td
                      className="max-sm:ps-[46px] sm:px-3 sm:py-2.5"
                      style={{ color: 'var(--text-secondary)' }}
                    >
                      {entry.role}
                    </td>
                    <td className="rounded-e-xl max-sm:ms-auto sm:px-3 sm:py-2.5">
                      <span className="flex items-center justify-end gap-1">
                        {entry.phone && (
                          <>
                            <a
                              href={`tel:${entry.phone}`}
                              dir="ltr"
                              className="flex min-h-10 items-center gap-1.5 rounded-lg px-2 font-bold tabular-nums"
                              style={{ color: 'var(--color-brand-600)' }}
                            >
                              <Phone size={13} />
                              {toPersianDigits(entry.phone)}
                            </a>
                            <Tool
                              label={`کپی شماره‌ی ${entry.name}`}
                              onClick={() => copy(entry.phone as string)}
                            >
                              <Copy size={14} />
                            </Tool>
                          </>
                        )}
                        {entry.canEdit && (
                          <>
                            <Tool
                              label={`ویرایش ${entry.name}`}
                              onClick={() =>
                                setForm({
                                  contact: {
                                    id: entry.id,
                                    name: entry.name,
                                    phone: entry.phone ?? '',
                                    title: entry.role,
                                  },
                                })
                              }
                            >
                              <Pencil size={14} />
                            </Tool>
                            <Tool
                              label={`حذف ${entry.name}`}
                              danger
                              disabled={pendingKey !== null}
                              onClick={() => void remove(entry)}
                            >
                              <Trash2 size={14} />
                            </Tool>
                          </>
                        )}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          <ListEnd sentinel={sentinel} loading={list.isLoadingMore} />
        </Card>
      )}

      <Modal open={showingHistory} title="شماره‌های پیشین" onClose={() => setShowingHistory(false)}>
        <PastNumbers />
      </Modal>
      {form && (
        <ContactFormModal
          contact={form.contact}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null)
            void queryClient.invalidateQueries({ queryKey: queryKeys.phoneBook.all() })
          }}
        />
      )}
    </div>
  )
}

function Tool({
  label,
  danger = false,
  disabled,
  onClick,
  children,
}: {
  label: string
  danger?: boolean
  disabled?: boolean
  onClick: () => void
  children: React.ReactNode
}) {
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      disabled={disabled}
      onClick={onClick}
      className="flex h-9 w-9 items-center justify-center rounded-lg disabled:opacity-50"
      style={{ color: danger ? 'var(--color-danger)' : 'var(--text-tertiary)' }}
    >
      {children}
    </button>
  )
}

/** اعضای رفته با هویتِ همان لحظه، و شماره‌های حذف‌شده‌ی مجتمع — فقط مدیر */
function PastNumbers() {
  const [page, setPage] = useState(1)
  const { run, pendingKey } = useAction()
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.phoneBook.history(page),
    queryFn: ({ signal }) =>
      api<{ items: HistoryEntry[]; meta: PageMeta }>(`/phone-book/history?page=${page}`, {
        signal,
      }),
  })

  if (isLoading) return <TableSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data?.items.length) return <EmptyState message="سابقه‌ای نیست." />

  return (
    <div className="flex flex-col gap-2">
      {data.items.map((entry) => (
        <div
          key={entry.key}
          className="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-small"
          style={{ backgroundColor: 'var(--surface-sunken)' }}
        >
          <span className="min-w-0">
            <span className="block font-bold" style={{ color: 'var(--text-primary)' }}>
              {entry.name}
            </span>
            <span className="block text-tiny" style={{ color: 'var(--text-tertiary)' }}>
              {[entry.categoryLabel, ...entry.units, entry.statusLabel, entry.endedAt]
                .filter(Boolean)
                .join(' · ')}
            </span>
          </span>
          <span className="flex items-center gap-2" style={{ color: 'var(--text-secondary)' }}>
            {entry.phone && <bdi className="tabular-nums">{toPersianDigits(entry.phone)}</bdi>}
            {entry.canReactivate && (
              <button
                type="button"
                aria-label={`برگرداندن ${entry.name}`}
                disabled={pendingKey !== null}
                onClick={() =>
                  void run(
                    () => api(`/phone-book/contacts/${entry.id}/reactivate`, { method: 'POST' }),
                    {
                      success: 'شماره به دفترچه برگشت.',
                      invalidate: [queryKeys.phoneBook.all()],
                    },
                  )
                }
                className="flex h-9 w-9 items-center justify-center rounded-lg"
                style={{ color: 'var(--color-brand-600)' }}
              >
                <RotateCcw size={14} />
              </button>
            )}
          </span>
        </div>
      ))}
      <Pager meta={data.meta} onChange={setPage} noun="سابقه" />
    </div>
  )
}
