import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { FileSignature, Loader2, Pencil, Save } from 'lucide-react'
import { z } from 'zod'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import type { PageMeta } from '@/shared/ui/Pager'
import { SearchInput } from '@/shared/ui/SearchInput'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { alertError, alertInfo, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { formatMoney, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { RialField } from '../billParts'

/** اجاره‌ی ثبت‌شده در «قراردادها» برای مالک یا مستأجرِ همین واحد */
interface ContractRent {
  amountRial: number
  person: string
}

interface RentRow {
  unitId: number
  unitNumber: string
  business: string | null
  owner: string | null
  tenant: string | null
  amountRial: number | null
  ownerContract: ContractRent | null
  tenantContract: ContractRent | null
}

const KEEP =
  'مبلغ فعلی این واحدها جایگزین می‌شود. واحدی که در «قراردادها» اجاره‌بها ندارد تغییر نمی‌کند.'

/** سه دکمه‌ی بالای جدول («جزئیات ۲»، بندِ ۱۲) */
const SOURCES = [
  {
    source: 'any',
    label: 'اعمال اجاره‌بها',
    text: `اجاره‌ی ماهانه‌ی همه‌ی واحدها از «قراردادها» در جدول نوشته می‌شود: اول قرارداد مالک و اگر نبود قرارداد مستأجر. ${KEEP}`,
  },
  {
    source: 'owner',
    label: 'اعمال اجاره‌بها مالک',
    text: `اجاره‌ی ماهانه‌ی همه‌ی واحدها فقط از قرارداد مالک هر واحد در جدول نوشته می‌شود. ${KEEP}`,
  },
  {
    source: 'tenant',
    label: 'اعمال اجاره‌بها مستأجر',
    text: `اجاره‌ی ماهانه‌ی همه‌ی واحدها فقط از قرارداد مستأجر هر واحد در جدول نوشته می‌شود. ${KEEP}`,
  },
] as const

const refresh = [queryKeys.bills.all(), queryKeys.dashboard.all()]

/** «تعیین اجاره‌بها» (۱۶/۹ و «جزئیات ۲»): اجاره‌ی ماهانه‌ی هر واحد به ریال؛ صدور از همین جدول می‌خواند. */
export function RentAmountsPage() {
  useDocumentTitle('تعیین اجاره‌بها')
  const queryClient = useQueryClient()
  const [q, setQ] = useState('')
  const [editing, setEditing] = useState<RentRow | null>(null)
  const [applying, setApplying] = useState<string | null>(null)
  const list = useInfiniteList<RentRow, { items: RentRow[]; meta: PageMeta }>(
    queryKeys.bills.rents(q),
    (page, signal) => api(`/rents?page=${page}&q=${encodeURIComponent(q)}`, { signal }),
    (row) => row.unitId,
  )

  async function apply({ source, label, text }: (typeof SOURCES)[number]) {
    if (!(await confirmAction({ title: label, text, confirmLabel: 'بله، اعمال شود' }))) return
    setApplying(source)
    try {
      const result = await api<{ message: string; without: string[] }>('/rents/from-contracts', {
        method: 'POST',
        body: { source },
      })
      await Promise.all(refresh.map((queryKey) => queryClient.invalidateQueries({ queryKey })))
      if (result.without.length > 0)
        void alertInfo(
          result.message,
          `در قراردادها برای این واحدها اجاره‌بهایی نبود و تغییری نکردند: ${toPersianDigits(result.without.join('، '))}`,
        )
      else toastSuccess(result.message)
    } catch (error) {
      alertError(error, 'اعمال اجاره‌بها ممکن نشد.')
    } finally {
      setApplying(null)
    }
  }

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="تعیین اجاره‌بها"
        text="همه‌ی مبلغ‌ها به ریال است و اجاره بر اساس همین جدول صادر می‌شود."
        back="/rent"
      />
      <Card>
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
          <SearchInput onSearch={setQ} placeholder="واحد، کسب و کار یا نام…" />
          <div className="flex flex-wrap items-center gap-2">
            {SOURCES.map((option) => (
              <button
                key={option.source}
                type="button"
                disabled={applying !== null}
                onClick={() => void apply(option)}
                className="flex items-center gap-1.5 rounded-xl border px-3.5 py-2.5 text-small font-semibold disabled:opacity-60"
                style={
                  option.source === 'any'
                    ? {
                        borderColor: 'var(--color-brand-500)',
                        backgroundColor: 'var(--color-brand-500)',
                        color: 'white',
                      }
                    : { borderColor: 'var(--border-default)', color: 'var(--text-primary)' }
                }
              >
                {applying === option.source ? (
                  <Loader2 size={15} className="animate-spin" />
                ) : (
                  <FileSignature size={15} />
                )}
                {option.label}
              </button>
            ))}
          </div>
        </div>
        {list.isLoading && <TableSkeleton rows={6} columns={5} />}
        {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
        {list.first && list.rows.length === 0 && (
          <EmptyState
            message={q ? 'واحدی با این جستجو نیست.' : 'هنوز واحدی ثبت نشده است.'}
            hint={
              q ? undefined : 'بعد از اینکه ساکنین عضو شدند، واحدها را در بخش «ساکنین» می‌بینید.'
            }
          />
        )}
        {list.rows.length > 0 && (
          /* فقط ردیف‌ها اسکرول می‌خورند؛ جستجو بیرون است و سرِ جدول می‌چسبد */
          <div
            role="region"
            aria-label="جدول اجاره‌بها"
            className="scrollbar-thin max-h-[70vh] overflow-auto rounded-xl border"
            style={{ borderColor: 'var(--border-subtle)' }}
          >
            <table
              className="w-full min-w-[680px] text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              <thead
                className="sticky top-0 z-10"
                style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
              >
                <tr>
                  {['واحد', 'کسب و کار', 'مالک', 'مستأجر', 'اجاره ماهانه (ریال)', ''].map(
                    (head) => (
                      <th key={head} className="px-3 py-3 text-start font-semibold">
                        {head || <span className="sr-only">ویرایش</span>}
                      </th>
                    ),
                  )}
                </tr>
              </thead>
              <tbody>
                {list.rows.map((row) => (
                  <tr
                    key={row.unitId}
                    className="border-t"
                    style={{ borderColor: 'var(--border-subtle)' }}
                  >
                    <td className="px-3 py-2.5 font-bold" style={{ color: 'var(--text-primary)' }}>
                      {toPersianDigits(row.unitNumber)}
                    </td>
                    <td className="px-3 py-2.5">{row.business ?? '—'}</td>
                    <td className="px-3 py-2.5">{row.owner ?? '—'}</td>
                    <td className="px-3 py-2.5">{row.tenant ?? '—'}</td>
                    <td
                      className="px-3 py-2.5 font-bold tabular-nums"
                      style={{ color: 'var(--text-primary)' }}
                    >
                      {row.amountRial === null ? '—' : formatMoney(row.amountRial)}
                    </td>
                    <td className="px-3 py-1.5">
                      <button
                        type="button"
                        aria-label={`ویرایش اجاره‌ی واحد ${toPersianDigits(row.unitNumber)}`}
                        onClick={() => setEditing(row)}
                        className="flex items-center gap-1.5 rounded-lg border px-3 py-1.5 font-semibold"
                        style={{
                          borderColor: 'var(--border-default)',
                          color: 'var(--text-primary)',
                        }}
                      >
                        <Pencil size={13} />
                        ویرایش
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
          </div>
        )}
      </Card>

      <Modal
        open={editing !== null}
        title={`اجاره‌ی واحد ${toPersianDigits(editing?.unitNumber ?? '')}`}
        onClose={() => setEditing(null)}
      >
        {editing && <RentForm row={editing} onDone={() => setEditing(null)} />}
      </Modal>
    </div>
  )
}

const schema = z.object({
  amount_rial: z
    .string()
    .regex(/^\d*$/, 'فقط عدد بنویسید')
    .refine((value) => value === '' || Number(value) >= 10_000, 'حداقل ۱۰٬۰۰۰ ریال'),
})

type FormValues = z.infer<typeof schema>

function RentForm({ row, onDone }: { row: RentRow; onDone: () => void }) {
  const queryClient = useQueryClient()
  const {
    register,
    handleSubmit,
    setValue,
    setError,
    control,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: { amount_rial: row.amountRial === null ? '' : String(row.amountRial) },
  })
  const amount = useWatch({ control, name: 'amount_rial' })

  async function save(values: FormValues) {
    try {
      const result = await api<{ message: string }>(`/rents/units/${row.unitId}`, {
        method: 'PUT',
        body: { amount_rial: values.amount_rial === '' ? null : Number(values.amount_rial) },
      })
      toastSuccess(result.message)
      await Promise.all(refresh.map((queryKey) => queryClient.invalidateQueries({ queryKey })))
      onDone()
    } catch (err) {
      const message = err instanceof ApiError ? err.errors.amount_rial?.[0] : undefined
      if (message) setError('amount_rial', { message })
      else alertError(err, 'ذخیره‌ی اجاره‌بها ممکن نشد.')
    }
  }

  return (
    <form
      onSubmit={(event) => void handleSubmit(save)(event)}
      className="flex flex-col gap-4"
      noValidate
    >
      <div className="flex flex-col gap-2.5">
        {(
          [
            ['مالک', row.ownerContract],
            ['مستأجر', row.tenantContract],
          ] as const
        ).map(([side, contract]) => (
          <button
            key={side}
            type="button"
            disabled={!contract}
            onClick={() =>
              contract &&
              setValue('amount_rial', String(contract.amountRial), { shouldValidate: true })
            }
            className={`flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-xl border px-4 py-3 text-small font-bold disabled:cursor-not-allowed ${contract ? '' : 'border-dashed'}`}
            style={
              contract
                ? { borderColor: 'var(--color-brand-500)', color: 'var(--color-brand-600)' }
                : { borderColor: 'var(--border-default)', color: 'var(--text-tertiary)' }
            }
          >
            اعمال اجاره‌بها {side}
            <span className="font-normal" style={{ color: 'var(--text-secondary)' }}>
              {contract
                ? `${contract.person} · ${formatMoney(contract.amountRial)} ریال`
                : `در «قراردادها» اجاره‌بهایی برای ${side} ثبت نشده است`}
            </span>
          </button>
        ))}
      </div>
      <RialField
        label="اجاره ماهانه (ریال)"
        amount={amount}
        error={errors.amount_rial?.message}
        {...register('amount_rial')}
      />
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-70"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        ذخیره
      </button>
    </form>
  )
}
