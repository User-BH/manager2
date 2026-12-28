import { useEffect, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Copy, CreditCard, Loader2, Receipt, Send, Timer, X } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { DocumentPicker } from '@/shared/ui/DocumentPicker'
import { TextField } from '@/shared/ui/Field'
import { GatewayForm } from '@/shared/ui/GatewayForm'
import { JalaliDatePicker } from '@/shared/ui/JalaliDatePicker'
import { UploadProgress } from '@/shared/ui/UploadProgress'
import { useApiAction } from '@/shared/hooks/useAction'
import { isUploadCancelled, useUpload } from '@/shared/hooks/useUpload'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { api, ApiError } from '@/shared/lib/api'
import { copyText } from '@/shared/lib/clipboard'
import { formatMoney, formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton } from '../communityParts'
import { Spec, type AdSpace, type Place } from './adParts'
import type { AdReservation } from './ReservationCard'

export type UnitSpace = Pick<
  AdSpace,
  | 'id'
  | 'name'
  | 'kindLabel'
  | 'code'
  | 'location'
  | 'floor'
  | 'widthCm'
  | 'heightCm'
  | 'isLit'
  | 'description'
  | 'cover'
  | 'files'
> & {
  priceRial: number
  periodDays: number
  unitLimit: number
  places: Place[]
  freePlaces: number
  freeFromLabel: string | null
}

interface Held {
  id: number
  placeNo: number
  unitId: number
  title: string | null
  secondsLeft: number
  onlineAction: string
}

export interface UnitSpaceResponse {
  space: UnitSpace
  units: { id: number; label: string; left: number }[]
  held: Held | null
  mine: AdReservation[]
  onlineEnabled: boolean
  card: { number?: string; holder?: string; bank?: string } | null
}

/** جایی که صفحه‌اش بسته شد؛ با تاخیرِ کوتاه، تا نصبِ دوباره‌ی همان صفحه (StrictMode) جا را رها نکند */
const leaving = new Map<number, number>()

/** پرداختِ جایی که نگه داشته شده: شمارشِ معکوس، درگاه یا رسید («جزئیات ۴»، بندِ ۱۰) */
export function Checkout({
  held,
  deadline,
  data,
  onExpire,
  onChange,
}: {
  held: Held
  deadline: number
  data: UnitSpaceResponse
  onExpire: () => void
  onChange: () => Promise<void>
}) {
  const [method, setMethod] = useState<'online' | 'receipt'>(
    data.onlineEnabled ? 'online' : 'receipt',
  )
  const [title, setTitle] = useState(held.title ?? '')
  const { call, isBusy } = useApiAction()
  // رسید فرستاده شد یا خودش انصراف داد: بسته شدنِ صفحه دیگر چیزی را رها نمی‌کند
  const settled = useRef(false)
  const client = useQueryClient()

  useEffect(() => {
    window.clearTimeout(leaving.get(held.id))
    return () => {
      if (settled.current) return
      leaving.set(
        held.id,
        window.setTimeout(() => {
          leaving.delete(held.id)
          void api(`/my-ad-spaces/reservations/${held.id}`, { method: 'DELETE' })
            .catch(() => undefined)
            .then(() => client.invalidateQueries({ queryKey: queryKeys.adSpaces.all() }))
        }, 300),
      )
    }
  }, [held.id, client])

  const giveUp = () =>
    void call(
      `/my-ad-spaces/reservations/${held.id}`,
      { method: 'DELETE' },
      {
        success: 'جا آزاد شد.',
        onDone: () => {
          settled.current = true
          void onChange()
        },
      },
    )

  return (
    <Card
      title={`پرداخت جای ${formatNumber(held.placeNo)}`}
      subtitle="تا پایان این مهلت کسی نمی‌تواند این جا را بگیرد. اگر از این صفحه بروید جا برای همه آزاد می‌شود."
      actions={
        <ActionButton label="انصراف" danger busy={isBusy} icon={<X size={13} />} onClick={giveUp} />
      }
    >
      <div className="flex flex-col gap-5">
        <Countdown
          deadline={deadline}
          onEnd={() => {
            settled.current = true
            onExpire()
          }}
        />
        <TextField
          label="عنوان تبلیغ (اختیاری)"
          placeholder="حراج پاییز، معرفی خدمات واحد…"
          maxLength={120}
          value={title}
          onChange={(event) => setTitle(event.target.value)}
        />
        <div role="group" aria-label="روش پرداخت" className="grid gap-3 sm:grid-cols-2">
          <MethodButton
            on={method === 'online'}
            disabled={!data.onlineEnabled}
            icon={CreditCard}
            title="درگاه پرداخت"
            text={
              data.onlineEnabled
                ? 'همان لحظه قطعی می‌شود.'
                : 'درگاه اینترنتی این مجتمع هنوز باز نشده است.'
            }
            onClick={() => setMethod('online')}
          />
          <MethodButton
            on={method === 'receipt'}
            icon={Receipt}
            title="کارت‌به‌کارت و رسید"
            text="جا تا تایید مدیر برای شما می‌ماند."
            onClick={() => setMethod('receipt')}
          />
        </div>
        {method === 'online' ? (
          <GatewayForm
            action={held.onlineAction}
            fields={{ title: title.trim() }}
            label={`پرداخت ${formatMoney(data.space.priceRial)} ریال`}
          />
        ) : (
          <ReceiptForm
            held={held}
            price={data.space.priceRial}
            card={data.card}
            title={title}
            onSent={() => {
              settled.current = true
              void onChange()
            }}
          />
        )}
      </div>
    </Card>
  )
}

function MethodButton({
  on,
  disabled = false,
  icon: Icon,
  title,
  text,
  onClick,
}: {
  on: boolean
  disabled?: boolean
  icon: typeof CreditCard
  title: string
  text: string
  onClick: () => void
}) {
  return (
    <button
      type="button"
      aria-pressed={on}
      disabled={disabled}
      onClick={onClick}
      className="flex items-start gap-3 rounded-2xl border-2 p-4 text-right disabled:opacity-60"
      style={{
        borderColor: on ? 'var(--color-brand-500)' : 'var(--border-default)',
        backgroundColor: on
          ? 'color-mix(in srgb, var(--color-brand-500) 7%, transparent)'
          : 'transparent',
      }}
    >
      <Icon size={20} className="mt-0.5 shrink-0" style={{ color: 'var(--color-brand-500)' }} />
      <span className="flex flex-col gap-0.5">
        <strong className="text-body" style={{ color: 'var(--text-primary)' }}>
          {title}
        </strong>
        <span className="text-small" style={{ color: 'var(--text-secondary)' }}>
          {text}
        </span>
      </span>
    </button>
  )
}

/** شمارشِ معکوس؛ مبنا ثانیه‌ی مانده‌ی سرور است، نه ساعتِ دستگاه */
function Countdown({ deadline, onEnd }: { deadline: number; onEnd: () => void }) {
  const [now, setNow] = useState(() => Date.now())
  const ended = useRef(false)
  const left = Math.max(0, Math.ceil((deadline - now) / 1000))

  useEffect(() => {
    const timer = window.setInterval(() => setNow(Date.now()), 500)
    return () => window.clearInterval(timer)
  }, [])
  useEffect(() => {
    if (left > 0 || ended.current) return
    ended.current = true
    onEnd()
  }, [left, onEnd])

  const urgent = left <= 60
  const clock = `${String(Math.floor(left / 60)).padStart(2, '0')}:${String(left % 60).padStart(2, '0')}`
  return (
    <div
      role="timer"
      aria-label="مهلت پرداخت"
      className="flex items-center justify-between gap-3 rounded-2xl px-4 py-3"
      style={{
        backgroundColor: `var(--tone-${urgent ? 'danger' : 'warning'}-bg)`,
        color: `var(--tone-${urgent ? 'danger' : 'warning'}-fg)`,
      }}
    >
      <span className="flex items-center gap-2 text-small font-semibold">
        <Timer size={18} />
        مهلت پرداخت
      </span>
      <strong dir="ltr" className="text-2xl font-extrabold tabular-nums">
        {toPersianDigits(clock)}
      </strong>
    </div>
  )
}

function ReceiptForm({
  held,
  price,
  card,
  title,
  onSent,
}: {
  held: Held
  price: number
  card: UnitSpaceResponse['card']
  title: string
  onSent: () => void
}) {
  const upload = useUpload()
  const [files, setFiles] = useState<File[]>([])
  const [paidOn, setPaidOn] = useState('')
  const [description, setDescription] = useState('')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function send() {
    if (files.length === 0) return setErrors({ receipts: 'فایل رسید را انتخاب کنید.' })
    const form = new FormData()
    files.forEach((file) => form.append('receipts[]', file))
    if (paidOn) form.append('paid_on', paidOn)
    if (description.trim()) form.append('description', description.trim())
    if (title.trim()) form.append('title', title.trim())
    setErrors({})
    setBusy(true)
    try {
      const result = await upload.send((options) =>
        api<{ message: string }>(`/my-ad-spaces/reservations/${held.id}/receipt`, {
          method: 'POST',
          body: form,
          ...options,
        }),
      )
      toastSuccess(result.message)
      onSent()
    } catch (error) {
      if (isUploadCancelled(error)) return
      const fields = error instanceof ApiError ? Object.entries(error.errors) : []
      setErrors(Object.fromEntries(fields.map(([key, [text]]) => [key.split('.')[0], text])))
      if (fields.length === 0) alertError(error, 'رسید فرستاده نشد.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="flex flex-col gap-4">
      {card ? (
        <dl
          className="grid gap-3 rounded-2xl p-4 text-small sm:grid-cols-2"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
        >
          <Spec label="مبلغ" value={`${formatMoney(price)} ریال`} />
          {card.number && (
            <div className="flex items-center gap-1.5">
              <dt>شماره کارت:</dt>
              <dd className="flex items-center gap-1">
                <bdi
                  dir="ltr"
                  className="font-bold tabular-nums"
                  style={{ color: 'var(--text-primary)' }}
                >
                  {card.number}
                </bdi>
                <button
                  type="button"
                  aria-label="کپی شماره کارت"
                  onClick={() =>
                    void copyText(card.number ?? '').then(() => toastSuccess('شماره کارت کپی شد.'))
                  }
                  className="flex h-9 w-9 items-center justify-center rounded-lg"
                  style={{ color: 'var(--color-brand-600)' }}
                >
                  <Copy size={15} />
                </button>
              </dd>
            </div>
          )}
          <Spec label="به نام" value={card.holder ?? null} />
          <Spec label="بانک" value={card.bank ?? null} />
        </dl>
      ) : (
        <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
          مدیر هنوز شماره کارتی ثبت نکرده است؛ پیش از واریز شماره را از او بگیرید.
        </p>
      )}
      <DocumentPicker
        label="فایل رسید"
        title="رسید را اینجا رها کنید یا برای انتخاب بزنید"
        files={files}
        onChange={(next) => {
          setFiles(next)
          setErrors({})
        }}
        error={errors.receipts}
      />
      <div className="grid gap-3 sm:grid-cols-2">
        <JalaliDatePicker
          label="تاریخ واریز (اختیاری)"
          value={paidOn}
          onChange={setPaidOn}
          error={errors.paid_on}
          maxToday
        />
        <TextField
          label="توضیحات (اختیاری)"
          maxLength={500}
          value={description}
          error={errors.description}
          onChange={(event) => setDescription(event.target.value)}
        />
      </div>
      <UploadProgress upload={upload} />
      <button
        type="button"
        disabled={busy}
        onClick={() => void send()}
        className="flex items-center justify-center gap-2 rounded-xl py-3.5 text-body font-bold text-white disabled:opacity-60"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {busy ? <Loader2 size={16} className="animate-spin" /> : <Send size={16} />}
        فرستادن رسید برای مدیر
      </button>
    </div>
  )
}
