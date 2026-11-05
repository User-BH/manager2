import { useCallback, useState } from 'react'
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ban, Copy, History, Pencil, Phone, Plus, RotateCcw } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { SearchInput } from '@/shared/ui/SearchInput'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { Pager } from '@/shared/ui/Pager'
import { UserAvatar } from '@/shared/ui/UserAvatar'
import { queryKeys } from '@/shared/lib/queryKeys'
import { api } from '@/shared/lib/api'
import { copyText } from '@/shared/lib/clipboard'
import { alertError, confirmAction, toastError, toastSuccess } from '@/shared/lib/alert'
import { useDocumentTitle } from '@/shared/hooks'
import { ContactFormModal, type ContactValues } from './ContactFormModal'

interface Entry {
  key: string
  source: 'member' | 'contact'
  id: number
  name: string
  phone: string | null
  category: string
  categoryLabel: string
  units: string[]
  title: string | null
  hours: string | null
  note: string | null
  avatarUrl: string | null
  canEdit: boolean
}

interface HistoryEntry {
  key: string
  source: 'member' | 'contact'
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

interface BookResponse {
  items: Entry[]
  meta: PageMeta
  categories: { value: string; label: string }[]
  contactCategories: { value: string; label: string }[]
  can: { seeResidents: boolean; seeHistory: boolean; manage: boolean; configure: boolean }
  showResidents: boolean | null
}

/** شماره: در گوشی با لمس تماس (`tel:`، هرگز خودکار)، در دسکتاپ دیده و کپی می‌شود (سندِ واحد ۲۲) */
function PhoneActions({ phone }: { phone: string }) {
  return (
    <span className="flex shrink-0 items-center gap-1">
      <a
        href={`tel:${phone}`}
        dir="ltr"
        className="flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-small font-bold tabular-nums"
        style={{ color: 'var(--color-brand-600)' }}
      >
        <Phone size={13} />
        {phone}
      </a>
      <button
        type="button"
        aria-label={`کپیِ شماره‌ی ${phone}`}
        onClick={() =>
          void copyText(phone).then((ok) =>
            ok ? toastSuccess('شماره کپی شد.') : toastError('کپی ممکن نشد؛ شماره را دستی بردارید.'),
          )
        }
        className="flex h-7 w-7 items-center justify-center rounded-lg"
        style={{ color: 'var(--text-tertiary)' }}
      >
        <Copy size={13} />
      </button>
    </span>
  )
}

/**
 * دفترچه‌ی تلفنِ مجتمع (۱۴/۵؛ سندِ مدیر ۷، سندِ واحد ۱۹–۲۴): مدیران، مخاطبانِ غیرِ عضو و — اگر این بیننده مجاز باشد —
 * ساکنان، با جست‌وجو و دسته. آنچه دیده می‌شود را سرور تعیین می‌کند؛ این صفحه چیزی پنهان نمی‌کند.
 */
export function PhoneBookPage() {
  useDocumentTitle('دفترچه تلفن')
  const queryClient = useQueryClient()
  const [search, setSearch] = useState('')
  const [category, setCategory] = useState('')
  const [page, setPage] = useState(1)
  const [showingHistory, setShowingHistory] = useState(false)
  const [historyPage, setHistoryPage] = useState(1)
  const [form, setForm] = useState<{ contact: (ContactValues & { id: number }) | null } | null>(
    null,
  )

  const params = new URLSearchParams()
  if (search) params.set('q', search)
  if (category) params.set('category', category)

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.phoneBook.list({ search, category, page }),
    queryFn: ({ signal }) =>
      api<BookResponse>(`/phone-book?page=${page}&${params.toString()}`, { signal }),
    placeholderData: keepPreviousData,
  })

  const history = useQuery({
    queryKey: queryKeys.phoneBook.history({ search, page: historyPage }),
    queryFn: ({ signal }) =>
      api<{ items: HistoryEntry[]; meta: PageMeta }>(
        `/phone-book/history?page=${historyPage}&${search ? `q=${encodeURIComponent(search)}` : ''}`,
        { signal },
      ),
    enabled: showingHistory && Boolean(data?.can.seeHistory),
  })

  const refresh = () => void queryClient.invalidateQueries({ queryKey: queryKeys.phoneBook.all() })

  const handleSearch = useCallback((value: string) => {
    setSearch(value)
    setPage(1)
    setHistoryPage(1)
  }, [])

  async function act(
    path: string,
    fallback: string,
    body?: unknown,
    method: 'POST' | 'PUT' = 'POST',
  ) {
    try {
      const res = await api<{ message: string }>(path, { method, body })
      toastSuccess(res.message)
      refresh()
    } catch (err) {
      alertError(err, fallback)
    }
  }

  async function deactivate(entry: Entry) {
    const ok = await confirmAction({
      title: `«${entry.name}» غیرفعال شود؟`,
      text: 'از فهرستِ فعال بیرون می‌رود و در بخشِ تاریخی می‌ماند؛ حذف نمی‌شود.',
      confirmLabel: 'غیرفعال کن',
      danger: true,
    })
    if (ok) await act(`/phone-book/contacts/${entry.id}/deactivate`, 'غیرفعال‌کردن ممکن نشد.')
  }

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
            دفترچه تلفن
          </h1>
          {data && !data.can.seeResidents && (
            <p className="mt-1 text-body" style={{ color: 'var(--text-tertiary)' }}>
              مدیران و شماره‌های خدماتیِ مجتمع.
            </p>
          )}
        </div>
        <div className="flex flex-1 flex-wrap items-center justify-end gap-2">
          <SearchInput onSearch={handleSearch} placeholder="نام، شماره، واحد یا سرویس…" />
          <select
            aria-label="دسته"
            value={category}
            onChange={(e) => {
              setCategory(e.target.value)
              setPage(1)
            }}
            className="field rounded-xl px-3 py-2.5 text-body"
          >
            <option value="">همه‌ی دسته‌ها</option>
            {data?.categories.map((c) => (
              <option key={c.value} value={c.value}>
                {c.label}
              </option>
            ))}
          </select>
          {data?.can.manage && (
            <button
              onClick={() => setForm({ contact: null })}
              className="flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-body font-bold text-white"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              <Plus size={16} />
              مخاطبِ تازه
            </button>
          )}
        </div>
      </header>

      {isLoading && <TableSkeleton />}
      {error && <ErrorState error={error} onRetry={() => void refetch()} />}

      {data && (
        <Card title="مخاطبان">
          {data.items.length === 0 ? (
            <EmptyState message="مخاطبی با این جست‌وجو نیست." />
          ) : (
            <ul className="flex flex-col gap-2">
              {data.items.map((entry) => (
                <li
                  key={entry.key}
                  className="flex flex-wrap items-center justify-between gap-3 rounded-xl px-3.5 py-3"
                  style={{ backgroundColor: 'var(--surface-sunken)' }}
                >
                  <div className="flex min-w-0 items-center gap-3">
                    <UserAvatar name={entry.name} url={entry.avatarUrl} size={36} />
                    <div className="min-w-0">
                      <p
                        className="truncate text-body font-semibold"
                        style={{ color: 'var(--text-primary)' }}
                      >
                        {entry.name}
                      </p>
                      <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                        {[entry.categoryLabel, entry.title, ...entry.units, entry.hours]
                          .filter(Boolean)
                          .join(' · ')}
                      </p>
                      {entry.note && (
                        <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                          {entry.note}
                        </p>
                      )}
                    </div>
                  </div>
                  <div className="flex flex-wrap items-center gap-1">
                    {entry.phone && <PhoneActions phone={entry.phone} />}
                    {entry.canEdit && (
                      <>
                        <button
                          type="button"
                          aria-label={`ویرایش ${entry.name}`}
                          onClick={() =>
                            setForm({
                              contact: {
                                id: entry.id,
                                category: entry.category,
                                name: entry.name,
                                phone: entry.phone ?? '',
                                title: entry.title ?? '',
                                hours: entry.hours ?? '',
                                note: entry.note ?? '',
                              },
                            })
                          }
                          className="flex h-7 w-7 items-center justify-center rounded-lg"
                          style={{ color: 'var(--text-secondary)' }}
                        >
                          <Pencil size={13} />
                        </button>
                        <button
                          type="button"
                          aria-label={`غیرفعال‌کردن ${entry.name}`}
                          onClick={() => void deactivate(entry)}
                          className="flex h-7 w-7 items-center justify-center rounded-lg"
                          style={{ color: 'var(--color-danger)' }}
                        >
                          <Ban size={13} />
                        </button>
                      </>
                    )}
                  </div>
                </li>
              ))}
            </ul>
          )}
          <Pager meta={data.meta} onChange={setPage} noun="مخاطب" />
        </Card>
      )}

      {data?.can.configure && (
        <Card title="نمایشِ شماره‌ی ساکنان">
          <label
            className="flex items-start gap-2 text-body"
            style={{ color: 'var(--text-secondary)' }}
          >
            <input
              type="checkbox"
              checked={data.showResidents === true}
              onChange={(e) =>
                void act(
                  '/phone-book/settings',
                  'ذخیره‌ی تنظیم ممکن نشد.',
                  { show_residents: e.target.checked },
                  'PUT',
                )
              }
              className="mt-1"
            />
            ساکنان شماره‌ی مالکان و مستأجرانِ دیگر را در دفترچه ببینند. خاموش که باشد، ساکنان فقط
            مدیران و شماره‌های خدماتی را می‌بینند.
          </label>
        </Card>
      )}

      {data?.can.seeHistory && (
        <div>
          <button
            type="button"
            onClick={() => setShowingHistory((value) => !value)}
            className="flex items-center gap-1.5 rounded-lg border px-3 py-2 text-small font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
          >
            <History size={14} />
            مخاطبانِ غیرفعال و تاریخی
          </button>
        </div>
      )}

      {showingHistory && history.data && (
        <Card title="مخاطبانِ غیرفعال و تاریخی">
          {history.data.items.length === 0 ? (
            <EmptyState message="سابقه‌ای نیست." />
          ) : (
            <ul className="flex flex-col gap-2">
              {history.data.items.map((entry) => (
                <li
                  key={entry.key}
                  className="flex flex-wrap items-center justify-between gap-3 rounded-xl px-3.5 py-3"
                  style={{ backgroundColor: 'var(--surface-sunken)' }}
                >
                  <div className="min-w-0">
                    <p
                      className="truncate text-body font-semibold"
                      style={{ color: 'var(--text-primary)' }}
                    >
                      {entry.name}
                    </p>
                    <p className="mt-0.5 text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                      {[entry.categoryLabel, ...entry.units, entry.statusLabel, entry.endedAt]
                        .filter(Boolean)
                        .join(' · ')}
                    </p>
                  </div>
                  <div className="flex items-center gap-2">
                    {entry.phone && (
                      <span
                        dir="ltr"
                        className="text-small tabular-nums"
                        style={{ color: 'var(--text-secondary)' }}
                      >
                        {entry.phone}
                      </span>
                    )}
                    {entry.canReactivate && (
                      <button
                        type="button"
                        aria-label={`فعال‌کردن ${entry.name}`}
                        onClick={() =>
                          void act(
                            `/phone-book/contacts/${entry.id}/reactivate`,
                            'فعال‌کردن ممکن نشد.',
                          )
                        }
                        className="flex h-7 w-7 items-center justify-center rounded-lg"
                        style={{ color: 'var(--color-brand-600)' }}
                      >
                        <RotateCcw size={13} />
                      </button>
                    )}
                  </div>
                </li>
              ))}
            </ul>
          )}
          <Pager meta={history.data.meta} onChange={setHistoryPage} noun="سابقه" />
        </Card>
      )}

      {form && data && (
        <ContactFormModal
          contact={form.contact}
          categories={data.contactCategories}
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
