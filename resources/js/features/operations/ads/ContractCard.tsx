import { useState, type ReactNode } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import {
  Banknote,
  CalendarDays,
  Clock,
  Loader2,
  Pencil,
  Phone,
  Repeat,
  Save,
  Trash2,
  X,
} from 'lucide-react'
import { z } from 'zod'
import { ToneBadge } from '@/shared/ui/DocumentUi'
import { RialField, TextField } from '@/shared/ui/Field'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { Modal } from '@/shared/ui/Modal'
import { useApiAction } from '@/shared/hooks/useAction'
import { alertError, promptText, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { normalizeDigits } from '@/shared/lib/calculator'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { isoTodayInTehran } from '@/shared/lib/jalali'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton } from '../communityParts'
import type { AdContract, AdPayment } from './adParts'

/** قراردادِ یک برند: زمان، ساعتِ نمایش، تماس و حسابش. همین کارت در صفحه‌ی فضا و در «قراردادها» است. */
export function ContractCard({
  contract,
  heading,
  onEdit,
  onRenew,
  removable = false,
  children,
}: {
  contract: AdContract
  /** در «قراردادها»: پیوند به فضایش */
  heading?: ReactNode
  onEdit?: () => void
  onRenew?: () => void
  /** کارتِ تمام‌شده را می‌شود از این صفحه برداشت؛ در تاریخچه می‌ماند */
  removable?: boolean
  children?: ReactNode
}) {
  const { call, isBusy } = useApiAction()
  const [paying, setPaying] = useState(false)

  async function cancel() {
    const reason = await promptText({
      title: `لغو قرارداد «${contract.brand}»`,
      text: 'دلیل در تاریخچه می‌ماند.',
      placeholder: 'دلیل لغو',
      confirmLabel: 'لغو قرارداد',
      required: true,
    })
    if (reason === null) return
    await call(
      `/ad-spaces/bookings/${contract.id}/cancel`,
      { method: 'POST', body: { reason } },
      { success: 'قرارداد لغو شد.', invalidate: [queryKeys.adSpaces.all()] },
    )
  }

  const removeCard = () =>
    call(
      `/ad-spaces/bookings/${contract.id}/card`,
      { method: 'DELETE' },
      {
        confirm: {
          title: `کارت «${contract.brand}» حذف شود؟`,
          text: 'فقط از این صفحه برداشته می‌شود؛ قرارداد، فایل‌ها و دریافتی‌هایش در تاریخچه می‌ماند.',
          confirmLabel: 'حذف کارت',
          danger: true,
        },
        success: 'کارت حذف شد.',
        invalidate: [queryKeys.adSpaces.all()],
      },
    )

  return (
    <li
      aria-label={contract.brand}
      className="flex flex-col gap-3 rounded-2xl p-4 text-small leading-6"
      style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
    >
      <span className="flex flex-wrap items-center justify-between gap-2">
        <span className="flex flex-wrap items-center gap-2">
          <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
            {contract.brand}
          </strong>
          <ToneBadge label={contract.statusLabel} color={contract.statusColor} />
          {contract.fromUnit && <ToneBadge label="خرید واحد" color="sky" />}
          {contract.contractNo && <span>شماره {toPersianDigits(contract.contractNo)}</span>}
          {heading}
        </span>
        <span className="flex flex-wrap gap-2">
          {onRenew && (
            <ActionButton
              label="تمدید"
              ariaLabel={`تمدید قرارداد ${contract.brand}`}
              icon={<Repeat size={13} />}
              onClick={onRenew}
            />
          )}
          {contract.canEdit && onEdit && (
            <ActionButton
              label="ویرایش"
              ariaLabel={`ویرایش قرارداد ${contract.brand}`}
              icon={<Pencil size={13} />}
              onClick={onEdit}
            />
          )}
          {contract.canEdit && contract.endsOn >= isoTodayInTehran() && (
            <ActionButton
              label="لغو"
              ariaLabel={`لغو قرارداد ${contract.brand}`}
              danger
              busy={isBusy}
              icon={<X size={13} />}
              onClick={() => void cancel()}
            />
          )}
          {removable && contract.isOver && (
            <ActionButton
              label="حذف"
              ariaLabel={`حذف کارت ${contract.brand}`}
              danger
              busy={isBusy}
              icon={<Trash2 size={13} />}
              onClick={() => void removeCard()}
            />
          )}
        </span>
      </span>
      <span className="flex flex-wrap gap-x-5 gap-y-1">
        <span className="flex items-center gap-1.5">
          <CalendarDays size={13} />
          {contract.startLabel} تا {contract.endLabel} ({formatNumber(contract.days)} روز)
        </span>
        <span className="flex items-center gap-1.5">
          <Clock size={13} />
          نمایش: {contract.showDays}، {contract.showHours}
        </span>
        <a href={`tel:${contract.contactPhone}`} className="flex items-center gap-1.5">
          <Phone size={13} />
          {[contract.contactName, toPersianDigits(contract.contactPhone)]
            .filter(Boolean)
            .join(' · ')}
        </a>
      </span>
      <Account contract={contract} onPay={() => setPaying(true)} />
      {contract.note && <p className="whitespace-pre-line">{contract.note}</p>}
      {contract.cancelReason && (
        <p>
          دلیل لغو: {contract.cancelReason}
          {contract.cancelledAt && ` (${contract.cancelledAt})`}
        </p>
      )}
      {contract.createdAt && (
        <p style={{ color: 'var(--text-tertiary)' }}>ثبت: {contract.createdAt}</p>
      )}
      {children}
      {paying && (
        <Modal open title={`دریافت از ${contract.brand}`} onClose={() => setPaying(false)}>
          <PaymentForm contract={contract} onDone={() => setPaying(false)} />
        </Modal>
      )}
    </li>
  )
}

/** مبلغ، رسیده و مانده با نوارِ پیشرفت، و ردیف‌های دریافتی */
function Account({ contract, onPay }: { contract: AdContract; onPay: () => void }) {
  const { amountRial, paidRial, leftRial, payments } = contract
  const open = leftRial === null ? contract.canEdit : leftRial > 0
  return (
    <div
      className="flex flex-col gap-2 rounded-xl p-3"
      style={{ backgroundColor: 'var(--surface-base)' }}
    >
      <span className="flex flex-wrap items-center justify-between gap-2">
        <span className="flex flex-wrap items-center gap-x-4 gap-y-1">
          <Banknote size={14} aria-hidden />
          {amountRial === null ? (
            <span>مبلغ قرارداد نوشته نشده</span>
          ) : (
            <span>
              مبلغ <b style={{ color: 'var(--text-primary)' }}>{formatMoney(amountRial)}</b> ریال
            </span>
          )}
          <span>دریافت‌شده {formatMoney(paidRial)} ریال</span>
          {leftRial !== null &&
            (leftRial > 0 ? (
              <b style={{ color: 'var(--color-danger)' }}>مانده {formatMoney(leftRial)} ریال</b>
            ) : (
              <ToneBadge label="تسویه شده" color="emerald" />
            ))}
        </span>
        {open && (
          <ActionButton
            label="ثبت دریافتی"
            ariaLabel={`ثبت دریافتی ${contract.brand}`}
            onClick={onPay}
          />
        )}
      </span>
      {amountRial !== null && (
        <span
          aria-hidden
          className="h-1.5 overflow-hidden rounded-full"
          style={{ backgroundColor: 'var(--surface-sunken)' }}
        >
          <span
            className="block h-full rounded-full"
            style={{
              width: `${Math.min(100, (paidRial / Math.max(1, amountRial)) * 100)}%`,
              backgroundColor: 'var(--state-success)',
            }}
          />
        </span>
      )}
      {payments.length > 0 && (
        <ul aria-label={`دریافتی‌های ${contract.brand}`} className="flex flex-col gap-1">
          {payments.map((payment) => (
            <PaymentLine key={payment.id} payment={payment} />
          ))}
        </ul>
      )}
    </div>
  )
}

function PaymentLine({ payment }: { payment: AdPayment }) {
  const { call, isBusy } = useApiAction()
  const label = `${formatMoney(payment.amountRial)} ریال`

  async function discard() {
    const reason = await promptText({
      title: `دریافتی ${label} باطل شود؟`,
      text: 'ردیف با دلیلش می‌ماند ولی دیگر حساب نمی‌شود.',
      placeholder: 'دلیل',
      confirmLabel: 'باطل کن',
      required: true,
    })
    if (reason === null) return
    await call(
      `/ad-spaces/payments/${payment.id}/void`,
      { method: 'POST', body: { reason } },
      { success: 'دریافتی باطل شد.', invalidate: [queryKeys.adSpaces.all()] },
    )
  }

  return (
    <li className="flex flex-wrap items-center justify-between gap-2">
      <span style={{ textDecoration: payment.voidReason === null ? undefined : 'line-through' }}>
        {[payment.date, label, payment.note].filter(Boolean).join(' · ')}
      </span>
      {payment.voidReason === null ? (
        <button
          type="button"
          disabled={isBusy}
          aria-label={`باطل کردن دریافتی ${label}`}
          onClick={() => void discard()}
          className="min-h-9 px-2 font-semibold disabled:opacity-60"
          style={{ color: 'var(--color-danger)' }}
        >
          باطل کردن
        </button>
      ) : (
        <span>باطل شده: {payment.voidReason}</span>
      )}
    </li>
  )
}

const schema = z.object({
  amount_rial: z
    .string()
    .transform((value) => normalizeDigits(value).replace(/[,٬\s]/g, ''))
    .refine((value) => /^\d+$/.test(value) && Number(value) >= 10_000, 'حداقل ۱۰٬۰۰۰ ریال'),
  paid_on: z.string().min(1, 'تاریخ دریافت را انتخاب کنید'),
  note: z.string().max(255),
})

type PaymentInput = z.input<typeof schema>

function PaymentForm({ contract, onDone }: { contract: AdContract; onDone: () => void }) {
  const client = useQueryClient()
  const {
    register,
    control,
    setValue,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<PaymentInput, unknown, z.output<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: {
      amount_rial: contract.leftRial ? String(contract.leftRial) : '',
      paid_on: isoTodayInTehran(),
      note: '',
    },
  })
  const paidOn = useWatch({ control, name: 'paid_on' })

  async function save(values: z.output<typeof schema>) {
    try {
      const { message } = await api<{ message: string }>(
        `/ad-spaces/bookings/${contract.id}/payments`,
        {
          method: 'POST',
          body: {
            ...values,
            amount_rial: Number(values.amount_rial),
            note: values.note || null,
          },
        },
      )
      toastSuccess(message)
      void client.invalidateQueries({ queryKey: queryKeys.adSpaces.all() })
      onDone()
    } catch (error) {
      const fields = error instanceof ApiError ? Object.entries(error.errors) : []
      fields.forEach(([field, [message]]) => setError(field as keyof PaymentInput, { message }))
      if (fields.length === 0) alertError(error, 'ثبت دریافتی ممکن نشد.')
    }
  }

  return (
    <form
      noValidate
      onSubmit={(event) => void handleSubmit(save)(event)}
      className="flex flex-col gap-4"
    >
      <RialField
        label="مبلغ به ریال"
        error={errors.amount_rial?.message}
        {...register('amount_rial')}
      />
      <JalaliDatePicker
        label="تاریخ دریافت"
        maxToday
        value={paidOn}
        onChange={(value) => setValue('paid_on', value, { shouldValidate: true })}
        error={errors.paid_on?.message}
      />
      <TextField
        label="توضیح (اختیاری)"
        placeholder="شماره چک، کارت به کارت…"
        {...register('note')}
      />
      <button
        type="submit"
        disabled={isSubmitting}
        className="flex items-center justify-center gap-2 rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        ثبت دریافتی
      </button>
    </form>
  )
}
