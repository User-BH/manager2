import { useRef, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { ArrowRight, Upload, Loader2, AlertCircle, CheckCircle2 } from 'lucide-react'
import { z } from 'zod'
import { Card } from '@/shared/ui/Card'
import { TextField } from '@/shared/ui/Field'
import { GatewayForm, useGatewayError } from './GatewayForm'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { UploadProgress } from '@/shared/ui/UploadProgress'
import { isUploadCancelled, useUpload } from '@/shared/hooks/useUpload'
import { RECEIPT_EXTENSIONS, acceptFor, uploadProblem } from '@/shared/lib/upload'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { api, ApiError } from '@/shared/lib/api'
import { formatMoney } from '@/shared/lib/format'

const receiptSchema = z.object({
  amount: z.coerce.number({ message: 'مبلغ را وارد کنید' }).min(1000, 'مبلغ باید حداقل ۱۰۰۰ باشد'),
  paid_on: z.string().optional(),
  description: z.string().max(500).optional(),
})

type ReceiptInput = z.input<typeof receiptSchema>
type ReceiptValues = z.output<typeof receiptSchema>

interface PayResponse {
  bill: {
    id: number
    name: string
    unitLabel: string
    periodLabel: string
    totalAmount: number
    paidAmount: number
    remaining: number
    /** سهمِ همین شخص و مانده‌اش (۱۴/۲؛ سندِ مدیر ۱۱.۸) — مبلغِ پرداخت از این، نه از کلِ قبض */
    yourShare?: number
    yourDue?: number
    responsibleLabel?: string | null
    statusLabel: string
    dueDate: string | null
  }
  currency: string
  onlineEnabled: boolean
  onlineAction: string
  /** کارتِ مقصدِ کارت‌به‌کارت؛ اگر مدیر تعریف نکرده باشد null است (R22). */
  card: { number?: string; holder?: string; bank?: string } | null
}

export function PayBillPage() {
  const { billId } = useParams()
  const queryClient = useQueryClient()
  const [done, setDone] = useState<string | null>(null)
  const [formError, setFormError] = useState<string | null>(null)
  const fileRef = useRef<HTMLInputElement>(null)
  // پیشرفت و لغوِ ارسالِ رسید (مرحلهٔ ۵ · فاز ۶)
  const upload = useUpload()

  const [params, setParams] = useSearchParams()
  useGatewayError(params, (next) => setParams(next, { replace: true }))

  useDocumentTitle('پرداخت قبض')

  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.payments.forBill(billId ?? ''),
    queryFn: ({ signal }) => api<PayResponse>(`/pay/${billId}`, { signal }),
  })

  const {
    register,
    handleSubmit,
    setError,
    setValue,
    control,
    formState: { errors, isSubmitting },
  } = useForm<ReceiptInput, unknown, ReceiptValues>({ resolver: zodResolver(receiptSchema) })
  const paidOn = useWatch({ control, name: 'paid_on' })

  /*
   * ⚠️ `handleSubmit(onSubmit)` اینجا **بسته** می‌شود، نه در JSX.
   *
   * صورتِ مستقیمِ `onSubmit={handleSubmit(onSubmit)}` هنگامِ **رندر**
   * فراخوانی می‌شود. و چون `onSubmit` یک ref می‌خواند
   * (`fileRef.current`), کامپایلرِ React آن را خواندنِ زمانِ رندر
   * می‌بیند — که ناخالص است و کامپوننت را از حافظه‌سپاری بیرون می‌گذارد.
   *
   * با این پوشش، فراخوانی به لحظه‌ی ارسالِ فرم موکول می‌شود؛ همان‌جا که
   * ref واقعاً مقدار دارد.
   */
  function submitForm(event: React.FormEvent<HTMLFormElement>) {
    void handleSubmit(onSubmit)(event)
  }

  async function onSubmit(values: ReceiptValues) {
    const file = fileRef.current?.files?.[0]

    if (!file) {
      setFormError('فایل رسید را انتخاب کنید.')
      return
    }

    // 🔴 پیش از فرستادن (مرحلهٔ ۵ · فاز ۶): عکسِ ۸ مگابایتیِ دوربین کامل آپلود و بعد رد می‌شد
    const problem = uploadProblem(file, RECEIPT_EXTENSIONS)
    if (problem) {
      setFormError(problem)
      return
    }

    setFormError(null)

    const form = new FormData()
    form.append('amount', String(values.amount))
    if (values.paid_on) form.append('paid_on', values.paid_on)
    if (values.description) form.append('description', values.description)
    form.append('receipt', file)

    try {
      const result = await upload.send((options) =>
        api<{ message: string }>(`/pay/${billId}/receipt`, {
          method: 'POST',
          body: form,
          ...options,
        }),
      )
      setDone(result.message)
      // فهرستِ صورت‌حساب‌ها باید همین حالا «رسید در انتظار» را نشان دهد، نه نسخه‌ی حافظه را
      void queryClient.invalidateQueries({ queryKey: queryKeys.bills.all() })
    } catch (err) {
      if (isUploadCancelled(err)) {
        // لغو خطا نیست؛ فایل در فرم مانده و همان دکمه دوباره می‌فرستد
        setFormError('ارسال لغو شد. هر وقت خواستید دوباره بفرستید.')
        return
      }

      if (err instanceof ApiError) {
        let handled = false
        for (const [field, messages] of Object.entries(err.errors)) {
          if (field === 'receipt') {
            setFormError(messages[0])
            handled = true
            continue
          }
          setError(field as keyof ReceiptInput, { message: messages[0] })
          handled = true
        }
        if (!handled) setFormError(err.message)
      } else {
        setFormError('ارتباط با سرور برقرار نشد.')
      }
    }
  }

  if (isLoading) return <FormSkeleton fields={3} />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  // پاسخِ پیش از ۱۴/۲ سهم ندارد: همان مانده‌ی قبض
  const due = data.bill.yourDue ?? data.bill.remaining

  if (due <= 0) {
    return (
      <div className="flex flex-col gap-5">
        <Link
          to="/my-bills"
          className="inline-flex items-center gap-1.5 text-[13px] font-medium"
          style={{ color: 'var(--text-secondary)' }}
        >
          <ArrowRight size={15} />
          بازگشت به صورت‌حساب‌ها
        </Link>
        <Card>
          <p
            role="status"
            className="text-[13.5px] leading-7"
            style={{ color: 'var(--text-primary)' }}
          >
            {data.bill.remaining > 0
              ? `سهمی از ${data.bill.name} ${data.bill.periodLabel} برای پرداختِ شما نمانده است.${data.bill.responsibleLabel ? ` مسئولِ پرداختِ باقی‌مانده: ${data.bill.responsibleLabel}.` : ''}`
              : `${data.bill.name} ${data.bill.periodLabel} تسویه شده است.`}
          </p>
        </Card>
      </div>
    )
  }

  return (
    <div className="flex flex-col gap-5" data-money-flow>
      <header>
        <Link
          to="/my-bills"
          className="mb-3 inline-flex items-center gap-1.5 text-[13px] font-medium"
          style={{ color: 'var(--text-secondary)' }}
        >
          <ArrowRight size={15} />
          بازگشت به صورت‌حساب‌ها
        </Link>

        <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
          پرداخت {data.bill.name} {data.bill.periodLabel}
        </h1>
        <p className="mt-1 text-[13px]" style={{ color: 'var(--text-tertiary)' }}>
          {data.bill.unitLabel}
          {data.bill.dueDate && ` · سررسید ${data.bill.dueDate}`}
        </p>
      </header>

      <Card>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <span className="text-[13px]" style={{ color: 'var(--text-secondary)' }}>
            مبلغ قابل پرداخت
          </span>
          <span
            className="tabular-nums text-2xl font-extrabold"
            style={{ color: 'var(--state-success)' }}
          >
            {formatMoney(due)}{' '}
            <span className="text-sm font-normal" style={{ color: 'var(--text-tertiary)' }}>
              {data.currency}
            </span>
          </span>
        </div>
      </Card>

      {data.onlineEnabled ? (
        <Card title="پرداخت آنلاین" delay={0.05}>
          <GatewayForm action={data.onlineAction} />
        </Card>
      ) : (
        <div
          className="flex items-center gap-2 rounded-xl px-4 py-3 text-[13px]"
          style={{
            backgroundColor: 'color-mix(in srgb, var(--color-accent-500) 13%, transparent)',
            color: 'var(--color-accent-600)',
          }}
        >
          <AlertCircle size={16} />
          درگاه پرداخت آنلاین برای این مجتمع فعال نیست. لطفاً رسید واریز خود را آپلود کنید.
        </div>
      )}

      {/*
        کارتِ مقصد (R22). پیش از این، ساکنِ مجتمعی که درگاه نداشت دکمه‌ی
        «آپلود رسید» را می‌دید ولی هیچ‌جا نمی‌گفت پول را کجا بفرستد.
      */}
      {data.card && (
        <Card
          title="واریز کارت‌به‌کارت"
          subtitle="مبلغ را به این کارت واریز و رسیدش را ثبت کنید"
          delay={0.08}
        >
          <dl className="flex flex-col gap-2 text-[13px]">
            {data.card.number && (
              <div className="flex items-center justify-between gap-3">
                <dt style={{ color: 'var(--text-tertiary)' }}>شماره کارت</dt>
                <dd
                  className="font-bold tabular-nums"
                  dir="ltr"
                  style={{ color: 'var(--text-primary)' }}
                >
                  {data.card.number}
                </dd>
              </div>
            )}
            {data.card.holder && (
              <div className="flex items-center justify-between gap-3">
                <dt style={{ color: 'var(--text-tertiary)' }}>به نام</dt>
                <dd style={{ color: 'var(--text-primary)' }}>{data.card.holder}</dd>
              </div>
            )}
            {data.card.bank && (
              <div className="flex items-center justify-between gap-3">
                <dt style={{ color: 'var(--text-tertiary)' }}>بانک</dt>
                <dd style={{ color: 'var(--text-primary)' }}>{data.card.bank}</dd>
              </div>
            )}
          </dl>
        </Card>
      )}

      <Card title="ثبت رسید واریز" subtitle="پس از تایید مدیر، از بدهی شما کسر می‌شود" delay={0.1}>
        {done ? (
          <div className="flex flex-col items-center gap-2 py-6 text-center">
            <CheckCircle2 size={34} style={{ color: 'var(--state-success)' }} />
            <p className="text-sm font-semibold" style={{ color: 'var(--text-primary)' }}>
              {done}
            </p>
            <Link
              to="/my-bills"
              className="mt-2 text-[13px] font-semibold"
              style={{ color: 'var(--color-brand-600)' }}
            >
              بازگشت به صورت‌حساب‌ها
            </Link>
          </div>
        ) : (
          <form onSubmit={submitForm} className="flex flex-col gap-4">
            {formError && (
              <div
                className="flex items-center gap-2 rounded-xl px-3.5 py-2.5 text-xs"
                style={{
                  backgroundColor: 'color-mix(in srgb, var(--color-danger) 12%, transparent)',
                  color: 'var(--color-danger)',
                }}
              >
                <AlertCircle size={15} className="shrink-0" />
                {formError}
              </div>
            )}

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <TextField
                label="مبلغ واریزی"
                type="number"
                defaultValue={due}
                error={errors.amount?.message}
                {...register('amount')}
              />
              <JalaliDatePicker
                label="تاریخ واریز (اختیاری)"
                value={paidOn ?? ''}
                onChange={(value) => setValue('paid_on', value)}
                error={errors.paid_on?.message}
                maxToday
              />
            </div>

            <TextField
              label="توضیحات (اختیاری)"
              error={errors.description?.message}
              {...register('description')}
            />

            <div className="flex flex-col gap-1.5">
              <label
                htmlFor="pay-receipt-file"
                className="text-[13px] font-medium"
                style={{ color: 'var(--text-secondary)' }}
              >
                فایل رسید
              </label>
              <input
                id="pay-receipt-file"
                ref={fileRef}
                type="file"
                accept={acceptFor(RECEIPT_EXTENSIONS)}
                className="field w-full rounded-xl px-3 py-2.5 text-[13px] file:ml-3 file:rounded-lg file:border-0 file:px-3 file:py-1.5 file:text-white"
              />
              <p className="text-[11px]" style={{ color: 'var(--text-tertiary)' }}>
                تصویر یا PDF، حداکثر ۴ مگابایت
              </p>
            </div>

            <UploadProgress upload={upload} />

            <button
              type="submit"
              disabled={isSubmitting}
              className="mt-1 flex items-center justify-center gap-2 rounded-xl py-3.5 text-sm font-bold text-white disabled:opacity-70"
              style={{ backgroundColor: 'var(--color-accent-500)' }}
            >
              {isSubmitting ? <Loader2 size={16} className="animate-spin" /> : <Upload size={16} />}
              ثبت رسید
            </button>
          </form>
        )}
      </Card>
    </div>
  )
}
