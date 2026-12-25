import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, Pencil, Save } from 'lucide-react'
import { z } from 'zod'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { HistoryCard, ToneBadge } from '@/shared/ui/DocumentUi'
import { TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { Modal } from '@/shared/ui/Modal'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import type { PageMeta } from '@/shared/ui/Pager'
import { SearchInput } from '@/shared/ui/SearchInput'
import { TableSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { formatMoney, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'

interface RentRow {
  unitId: number
  unitNumber: string
  specs: string
  tenant: string | null
  owner: string | null
  amountRial: number | null
  startsOn: string | null
  endsOn: string | null
  startLabel: string | null
  endLabel: string | null
  ended: boolean
  note: string | null
  /** اجاره‌ی قراردادِ مستأجر (یا مالکِ بی مستأجر) در «قراردادها» (۱۶/۱۱) */
  contract?: {
    amountRial: number
    startsOn: string | null
    endsOn: string | null
    person: string
  } | null
  revisions: { at: string; by: string | null; text: string }[]
}

/** «تعیین اجاره‌بها» (۱۶/۹؛ «تجاری - مدیر»، مالی ۱): مبلغ (ریال) و مدتِ اجاره‌ی هر واحد؛ صدور از همین جدول می‌خواند. */
export function RentAmountsPage() {
  useDocumentTitle('تعیین اجاره‌بها')
  const [q, setQ] = useState('')
  const [editing, setEditing] = useState<RentRow | null>(null)
  const list = useInfiniteList<RentRow, { items: RentRow[]; meta: PageMeta }>(
    queryKeys.bills.rents(q),
    (page, signal) => api(`/rents?page=${page}&q=${encodeURIComponent(q)}`, { signal }),
    (row) => row.unitId,
  )

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title="تعیین اجاره‌بها"
        text="مبلغ‌ها به ریال است و اجاره بر اساس همین جدول صادر می‌شود."
        back="/rent"
      />
      <Card>
        <div className="mb-4">
          <SearchInput onSearch={setQ} placeholder="شماره واحد یا نام…" />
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
          <div className="overflow-x-auto">
            <table
              className="w-full min-w-[760px] text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              <thead style={{ color: 'var(--text-tertiary)' }}>
                <tr>
                  {['واحد', 'مشخصات', 'مستأجر', 'مدت اجاره', 'اجاره‌ی ماهانه (ریال)', ''].map(
                    (head) => (
                      <th key={head} className="px-2 pb-3 text-start font-medium">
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
                    <td
                      className="px-2 py-2.5 font-semibold"
                      style={{ color: 'var(--text-primary)' }}
                    >
                      {toPersianDigits(row.unitNumber)}
                    </td>
                    <td className="px-2 py-2.5">{row.specs || '—'}</td>
                    <td className="px-2 py-2.5">{row.tenant ?? '—'}</td>
                    <td className="px-2 py-2.5">
                      <span className="flex flex-wrap items-center gap-2">
                        {row.startLabel || row.endLabel
                          ? `${row.startLabel ?? '…'} تا ${row.endLabel ?? '…'}`
                          : '—'}
                        {row.ended && <ToneBadge label="تمام شده" color="rose" />}
                      </span>
                    </td>
                    <td
                      className="px-2 py-2.5 font-bold tabular-nums"
                      style={{ color: 'var(--text-primary)' }}
                    >
                      {row.amountRial === null ? '' : formatMoney(row.amountRial)}
                    </td>
                    <td className="px-2 py-1.5">
                      <button
                        type="button"
                        aria-label={`ویرایش اجاره‌ی واحد ${row.unitNumber}`}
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
          </div>
        )}
        <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
      </Card>

      <Modal
        open={editing !== null}
        title={`اجاره‌ی واحد ${editing?.unitNumber ?? ''}`}
        onClose={() => setEditing(null)}
      >
        {editing && <RentForm row={editing} onDone={() => setEditing(null)} />}
      </Modal>
    </div>
  )
}

const schema = z
  .object({
    amount_rial: z
      .string()
      .regex(/^\d*$/, 'عدد صحیح بنویسید')
      .refine((value) => value === '' || Number(value) >= 10_000, 'حداقل ۱۰٬۰۰۰ ریال'),
    starts_on: z.string(),
    ends_on: z.string(),
    note: z.string().max(255, 'حداکثر ۲۵۵ کاراکتر'),
  })
  .refine((values) => !values.starts_on || !values.ends_on || values.ends_on > values.starts_on, {
    path: ['ends_on'],
    message: 'پایان اجاره باید بعد از شروع آن باشد.',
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
    defaultValues: {
      amount_rial: row.amountRial === null ? '' : String(row.amountRial),
      starts_on: row.startsOn ?? '',
      ends_on: row.endsOn ?? '',
      note: row.note ?? '',
    },
  })
  const watched = useWatch({ control })

  function takeContract(contract: RentRow['contract']) {
    if (!contract) return
    setValue('amount_rial', String(contract.amountRial), { shouldValidate: true })
    // قراردادِ بی تاریخ مدتِ ثبت‌شده را پاک نمی‌کند
    if (contract.startsOn) setValue('starts_on', contract.startsOn)
    if (contract.endsOn) setValue('ends_on', contract.endsOn, { shouldValidate: true })
  }

  async function save(values: FormValues) {
    try {
      const result = await api<{ message: string }>(`/rents/units/${row.unitId}`, {
        method: 'PUT',
        body: {
          amount_rial: values.amount_rial === '' ? null : Number(values.amount_rial),
          starts_on: values.starts_on || null,
          ends_on: values.ends_on || null,
          note: values.note || null,
        },
      })
      toastSuccess(result.message)
      await Promise.all(
        [queryKeys.bills.all(), queryKeys.dashboard.all()].map((queryKey) =>
          queryClient.invalidateQueries({ queryKey }),
        ),
      )
      onDone()
    } catch (err) {
      const fields = err instanceof ApiError ? Object.entries(err.errors) : []
      fields.forEach(([field, [message]]) => setError(field as keyof FormValues, { message }))
      if (fields.length === 0) alertError(err, 'ذخیره‌ی اجاره‌بها ممکن نشد.')
    }
  }

  return (
    <div className="flex flex-col gap-5">
      <form
        onSubmit={(event) => void handleSubmit(save)(event)}
        className="flex flex-col gap-4"
        noValidate
      >
        {row.contract && (
          <button
            type="button"
            onClick={() => takeContract(row.contract)}
            className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-dashed px-4 py-3 text-small font-semibold"
            style={{ borderColor: 'var(--color-brand-500)', color: 'var(--color-brand-600)' }}
          >
            برداشتن از قراردادها
            <span style={{ color: 'var(--text-secondary)' }}>
              {row.contract.person} · {formatMoney(row.contract.amountRial)} ریال
            </span>
          </button>
        )}
        <TextField
          label="اجاره‌ی ماهانه (ریال)"
          inputMode="numeric"
          error={errors.amount_rial?.message}
          {...register('amount_rial')}
        />
        <div className="grid gap-4 sm:grid-cols-2">
          <JalaliDatePicker
            opens="bottom"
            label="شروع اجاره (اختیاری)"
            value={watched.starts_on ?? ''}
            onChange={(value) => setValue('starts_on', value, { shouldValidate: true })}
            error={errors.starts_on?.message}
          />
          <JalaliDatePicker
            opens="bottom"
            label="پایان اجاره (اختیاری)"
            value={watched.ends_on ?? ''}
            onChange={(value) => setValue('ends_on', value, { shouldValidate: true })}
            error={errors.ends_on?.message}
          />
        </div>
        <TextField label="توضیحات (اختیاری)" error={errors.note?.message} {...register('note')} />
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
      {row.revisions.length > 0 && (
        <HistoryCard
          rows={[...row.revisions]
            .reverse()
            .map((r) => ({ at: r.at, summary: r.text, note: null, actor: r.by }))}
        />
      )}
    </div>
  )
}
