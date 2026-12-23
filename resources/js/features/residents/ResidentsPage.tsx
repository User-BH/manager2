import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useForm, type UseFormRegisterReturn } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { useQueryClient } from '@tanstack/react-query'
import { Eye, ListFilter, Loader2, RotateCcw, Search, Trash2 } from 'lucide-react'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAutoFocus, useDocumentTitle } from '@/shared/hooks'
import { useAction } from '@/shared/hooks/useAction'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'

interface Row {
  id: number
  name: string
  roleLabel: string
  isActive: boolean
  unit: { number: string; linked: boolean } | null
  businessType: string | null
  businessName: string | null
}

interface Response {
  data: Row[]
  commercial: boolean
  meta: { currentPage: number; lastPage: number; total: number }
}

const SORTS = [
  { value: '', label: 'نام (الفبا)' },
  { value: 'last_name', label: 'نام خانوادگی' },
  { value: 'unit', label: 'شماره واحد' },
]

const ROLES = [
  { value: '', label: 'همه' },
  { value: 'owner', label: 'فقط مالک‌ها' },
  { value: 'tenant', label: 'فقط مستأجرها' },
]

/**
 * «ساکنین» (مرحلهٔ ۱۶ · فاز ۶): جدولِ خودکارِ اعضا با «نمای کلی» و «حذف». بالای جدول سه دکمه‌ی سند: جستجو، فیلتر و بازگشت.
 * شماره‌ی واحدی که جا نداشته با نشان دیده می‌شود؛ همان است که داشبوردِ مدیر را قفل کرده.
 */
export function ResidentsPage() {
  useDocumentTitle('ساکنین')
  // جست‌وجوی سراسری با `?search=` به همین جدول می‌آید
  const [params, setParams] = useSearchParams()
  const search = params.get('search') ?? ''
  const role = params.get('role') ?? ''
  const sort = params.get('sort') ?? ''
  const [searching, setSearching] = useState(search !== '')
  const [filtering, setFiltering] = useState(false)
  const { run, pendingKey } = useAction()
  const queryClient = useQueryClient()

  const { sentinel, ...list } = useInfiniteList<Row, Omit<Response, 'data'> & { items: Row[] }>(
    queryKeys.residents.list({ search, role, sort }),
    async (page, signal) => {
      const query = new URLSearchParams({ page: String(page), search, role, sort })
      const { data, ...rest } = await api<Response>(`/residents?${query.toString()}`, { signal })
      return { items: data, ...rest }
    },
    (row) => row.id,
  )
  const commercial = list.first?.commercial ?? false
  const changed = search !== '' || role !== '' || sort !== ''

  const apply = (next: { search?: string; role?: string; sort?: string }) =>
    setParams(
      (current) => {
        for (const [key, value] of Object.entries(next)) {
          if (value) current.set(key, value)
          else current.delete(key)
        }
        return current
      },
      { replace: true },
    )

  function back() {
    apply({ search: '', role: '', sort: '' })
    setSearching(false)
  }

  const remove = (row: Row) =>
    run(() => api(`/residents/${row.id}`, { method: 'DELETE' }), {
      key: row.id,
      confirm: {
        title: `مطمئنید می‌خواهید ${row.name} را از مجتمع حذف کنید؟`,
        text: 'دیگر داشبورد واحد این مجتمع را ندارد. اطلاعات ثبت‌شده‌ی واحد، سابقه و پرداخت‌ها می‌ماند.',
        confirmLabel: 'حذف از مجتمع',
        danger: true,
      },
      success: `${row.name} از مجتمع حذف شد.`,
      // همه‌چیز: جدول، دفترچه، قفلِ ظرفیت و کارت‌های داشبورد
      onDone: () => void queryClient.invalidateQueries(),
    })

  const button =
    'flex items-center gap-1.5 rounded-xl border px-4 py-2.5 text-small font-semibold disabled:opacity-50'
  const buttonStyle = (active: boolean) => ({
    borderColor: active ? 'var(--color-brand-500)' : 'var(--border-default)',
    color: active ? 'var(--color-brand-600)' : 'var(--text-primary)',
  })

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="ساکنین"
        text={
          <>
            {list.isLoading ? 'در حال بارگذاری…' : `${formatNumber(list.total)} نفر`}
            {' · '}
            <Link to="/units" className="font-semibold underline underline-offset-4">
              فهرست واحدها
            </Link>
          </>
        }
      >
        <button
          type="button"
          aria-expanded={searching}
          onClick={() => setSearching((open) => !open)}
          className={button}
          style={buttonStyle(searching)}
        >
          <Search size={15} />
          جستجو
        </button>
        <button
          type="button"
          onClick={() => setFiltering(true)}
          className={button}
          style={buttonStyle(role !== '' || sort !== '')}
        >
          <ListFilter size={15} />
          فیلتر
        </button>
        <button
          type="button"
          onClick={back}
          disabled={!changed && !searching}
          className={button}
          style={buttonStyle(false)}
        >
          <RotateCcw size={15} />
          بازگشت
        </button>
      </PageHeader>

      {searching && (
        <SearchForm key={search} search={search} onSearch={(value) => apply({ search: value })} />
      )}

      {list.isLoading && <TableSkeleton rows={6} columns={4} />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}

      {!list.isLoading && !list.error && (
        <Card>
          {list.rows.length === 0 ? (
            <EmptyState
              message={changed ? 'کسی با این مشخصات پیدا نشد.' : 'هنوز کسی عضو مجتمع نشده است.'}
              hint={changed ? undefined : 'از «دعوت» در منو شروع کنید؛ این جدول خودش پر می‌شود.'}
            />
          ) : (
            <table className="w-full text-start text-small">
              <thead className="max-sm:sr-only">
                <tr style={{ color: 'var(--text-tertiary)' }}>
                  <th className="px-3 pb-3 text-start font-medium">نام و نام خانوادگی</th>
                  <th className="px-3 pb-3 text-start font-medium">شماره واحد</th>
                  <th className="px-3 pb-3 text-start font-medium">مالک یا مستأجر</th>
                  {commercial && (
                    <th className="px-3 pb-3 text-start font-medium">نوع و نام کسب و کار</th>
                  )}
                  <th className="px-3 pb-3 text-end font-medium">عملیات</th>
                </tr>
              </thead>
              <tbody>
                {list.rows.map((row) => (
                  <tr
                    key={row.id}
                    className="odd:bg-[var(--surface-sunken)] max-sm:flex max-sm:flex-wrap max-sm:items-center max-sm:gap-x-3 max-sm:gap-y-1 max-sm:rounded-2xl max-sm:p-3"
                  >
                    <td
                      className="rounded-s-xl text-body font-bold max-sm:w-full sm:px-3 sm:py-3"
                      style={{ color: 'var(--text-primary)' }}
                    >
                      {row.name}
                      {!row.isActive && (
                        <span
                          className="ms-2 rounded-full px-2 py-0.5 text-tiny font-medium"
                          style={{
                            backgroundColor: 'var(--surface-sunken)',
                            color: 'var(--text-tertiary)',
                          }}
                        >
                          غیرفعال
                        </span>
                      )}
                    </td>
                    <td className="sm:px-3 sm:py-3" style={{ color: 'var(--text-secondary)' }}>
                      {row.unit ? (
                        <>
                          <span className="sm:hidden">واحد </span>
                          {toPersianDigits(row.unit.number)}
                          {!row.unit.linked && (
                            <span
                              className="ms-2 rounded-full px-2 py-0.5 text-tiny font-bold"
                              style={{
                                backgroundColor:
                                  'color-mix(in srgb, var(--color-danger) 12%, transparent)',
                                color: 'var(--color-danger)',
                              }}
                            >
                              نیاز به بررسی
                            </span>
                          )}
                        </>
                      ) : (
                        'واحد ننوشته'
                      )}
                    </td>
                    <td className="sm:px-3 sm:py-3" style={{ color: 'var(--text-secondary)' }}>
                      {row.roleLabel}
                    </td>
                    {commercial && (
                      <td className="sm:px-3 sm:py-3" style={{ color: 'var(--text-secondary)' }}>
                        {[row.businessType, row.businessName].filter(Boolean).join(' · ') || '—'}
                      </td>
                    )}
                    <td className="rounded-e-xl max-sm:mt-2 max-sm:w-full sm:px-3 sm:py-2">
                      <span className="flex justify-end gap-2">
                        <Link
                          to={`/residents/${row.id}`}
                          className="flex items-center justify-center gap-1.5 rounded-lg border px-3 py-2 font-semibold max-sm:flex-1"
                          style={{
                            borderColor: 'var(--border-default)',
                            color: 'var(--text-primary)',
                          }}
                        >
                          <Eye size={14} />
                          نمای کلی
                        </Link>
                        <button
                          type="button"
                          disabled={pendingKey !== null}
                          onClick={() => void remove(row)}
                          className="flex items-center justify-center gap-1.5 rounded-lg border px-3 py-2 font-semibold disabled:opacity-60 max-sm:flex-1"
                          style={{
                            borderColor: 'color-mix(in srgb, var(--color-danger) 35%, transparent)',
                            color: 'var(--color-danger)',
                          }}
                        >
                          {pendingKey === row.id ? (
                            <Loader2 size={14} className="animate-spin" />
                          ) : (
                            <Trash2 size={14} />
                          )}
                          حذف
                        </button>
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

      <Modal open={filtering} title="فیلتر ساکنین" onClose={() => setFiltering(false)}>
        <FilterForm
          role={role}
          sort={sort}
          onApply={(values) => {
            apply(values)
            setFiltering(false)
          }}
        />
      </Modal>
    </div>
  )
}

const searchSchema = z.object({ search: z.string().trim().max(60) })

/** «دکمه جستجو … بعد از نوشتن باید روی دکمه جستجو بزند»: با هر حرف چیزی فرستاده نمی‌شود */
function SearchForm({ search, onSearch }: { search: string; onSearch: (value: string) => void }) {
  const box = useAutoFocus<HTMLFormElement>(search === '')
  const { register, handleSubmit } = useForm({
    resolver: zodResolver(searchSchema),
    defaultValues: { search },
  })

  return (
    <form
      role="search"
      ref={box}
      onSubmit={handleSubmit((values) => onSearch(values.search))}
      className="flex gap-2"
    >
      <input
        {...register('search')}
        maxLength={60}
        aria-label="نام، شماره تلفن یا شماره واحد"
        placeholder="نام، شماره تلفن یا شماره واحد"
        className="field min-w-0 flex-1 rounded-xl px-4 py-3 text-body"
      />
      <button
        type="submit"
        className="rounded-xl px-6 text-body font-bold text-white"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        جستجو
      </button>
    </form>
  )
}

const filterSchema = z.object({
  role: z.enum(['', 'owner', 'tenant']).catch(''),
  sort: z.enum(['', 'last_name', 'unit']).catch(''),
})

function FilterForm({
  role,
  sort,
  onApply,
}: {
  role: string
  sort: string
  onApply: (values: z.output<typeof filterSchema>) => void
}) {
  const { register, handleSubmit } = useForm({
    resolver: zodResolver(filterSchema),
    defaultValues: filterSchema.parse({ role, sort }),
  })

  return (
    <form onSubmit={handleSubmit(onApply)} className="flex flex-col gap-5">
      <Choice legend="مالک یا مستأجر" options={ROLES} field={register('role')} />
      <Choice legend="به ترتیب" options={SORTS} field={register('sort')} />
      <button
        type="submit"
        className="rounded-xl py-3 text-body font-bold text-white"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        نمایش نتیجه
      </button>
    </form>
  )
}

function Choice({
  legend,
  options,
  field,
}: {
  legend: string
  options: { value: string; label: string }[]
  field: UseFormRegisterReturn
}) {
  return (
    <fieldset>
      <legend className="mb-2 text-small font-bold" style={{ color: 'var(--text-secondary)' }}>
        {legend}
      </legend>
      <div className="grid gap-2 sm:grid-cols-3">
        {options.map((option) => (
          <label
            key={option.value}
            className="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2.5 text-small has-checked:border-[var(--color-brand-500)]"
            style={{ color: 'var(--text-primary)' }}
          >
            <input type="radio" value={option.value} {...field} />
            {option.label}
          </label>
        ))}
      </div>
    </fieldset>
  )
}
