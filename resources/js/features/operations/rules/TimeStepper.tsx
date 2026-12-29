import { useEffect, useRef, useState } from 'react'
import { AnimatePresence, motion } from 'framer-motion'
import { ChevronDown, ChevronUp } from 'lucide-react'
import { toPersianDigits } from '@/shared/lib/format'
import { useTurn } from './useTurn'

const two = (value: number) => String(value).padStart(2, '0')

/**
 * انتخابِ ساعت با بالا و پایین بردنِ عددها («جزئیات ۱»، بندِ ۱۱): دکمه (با نگه داشتن، پشتِ سرِ هم)، کلیدهای جهت و تایپِ
 * مستقیمِ عدد. مقدار همیشه `HH:MM` ِ معتبر است؛ حالتِ نیمه‌کاره یا نادرستی وجود ندارد که خطا بخواهد.
 */
export function TimeStepper({
  label,
  value,
  onChange,
}: {
  label: string
  value: string
  onChange: (next: string) => void
}) {
  const [hour, minute] = value.split(':').map(Number)

  return (
    <div
      role="group"
      aria-label={label}
      className="flex flex-1 flex-col items-center gap-2 rounded-3xl border px-4 py-3"
      style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
    >
      <span className="text-small font-bold" style={{ color: 'var(--text-secondary)' }}>
        {label}
      </span>
      <div dir="ltr" className="flex items-center gap-2">
        <Wheel
          label={`ساعت ${label}`}
          value={hour}
          count={24}
          step={1}
          onChange={(next) => onChange(`${two(next)}:${two(minute)}`)}
        />
        <span
          aria-hidden="true"
          className="text-2xl font-black"
          style={{ color: 'var(--text-tertiary)' }}
        >
          :
        </span>
        <Wheel
          label={`دقیقه ${label}`}
          value={minute}
          count={60}
          step={5}
          onChange={(next) => onChange(`${two(hour)}:${two(next)}`)}
        />
      </div>
    </div>
  )
}

function Wheel({
  label,
  value,
  count,
  step,
  onChange,
}: {
  label: string
  value: number
  count: number
  step: number
  onChange: (next: number) => void
}) {
  // جهتِ حرکتِ عدد: بالا رفتن از پایین می‌آید و برعکس
  const [direction, setDirection] = useState(1)
  const typed = useRef<{ digits: string; at: number }>({ digits: '', at: 0 })
  const latest = useRef(value)
  useEffect(() => {
    latest.current = value
  })

  function move(by: number) {
    setDirection(Math.sign(by))
    // به مضربِ بعدیِ گام می‌رود، پس ۸:۰۷ با یک بار بالا بردن ۸:۱۰ می‌شود
    const base =
      by > 0 ? Math.floor(latest.current / step) * step : Math.ceil(latest.current / step) * step
    onChange((base + by * step + count) % count)
  }

  const box = useTurn(move)

  function onKeyDown(event: React.KeyboardEvent) {
    const steps = { ArrowUp: 1, ArrowDown: -1 }[event.key]
    if (steps !== undefined) {
      event.preventDefault()
      move(steps)
      return
    }
    const digit = /^[0-9۰-۹]$/.test(event.key) ? '۰۱۲۳۴۵۶۷۸۹'.indexOf(event.key) : -2
    if (digit === -2) return
    event.preventDefault()
    const pressed = digit === -1 ? event.key : String(digit)
    const fresh = Date.now() - typed.current.at > 1200
    const next = fresh ? pressed : (typed.current.digits + pressed).slice(-2)
    const accepted = Number(next) < count ? next : pressed
    typed.current = { digits: accepted, at: Date.now() }
    onChange(Number(accepted))
  }

  return (
    <div className="flex flex-col items-center">
      <StepButton label={`افزایش ${label}`} onStep={() => move(1)}>
        <ChevronUp size={20} />
      </StepButton>
      <div
        ref={box}
        role="spinbutton"
        tabIndex={0}
        aria-label={label}
        aria-valuenow={value}
        aria-valuemin={0}
        aria-valuemax={count - 1}
        aria-valuetext={toPersianDigits(two(value))}
        onKeyDown={onKeyDown}
        className="relative h-12 w-16 overflow-hidden rounded-2xl text-center text-2xl font-black tabular-nums"
        style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--color-brand-600)' }}
      >
        <AnimatePresence initial={false} custom={direction} mode="popLayout">
          <motion.span
            key={value}
            custom={direction}
            variants={{
              enter: (way: number) => ({ y: way * 26, opacity: 0 }),
              shown: { y: 0, opacity: 1 },
              leave: (way: number) => ({ y: way * -26, opacity: 0 }),
            }}
            initial="enter"
            animate="shown"
            exit="leave"
            transition={{ duration: 0.16 }}
            className="absolute inset-0 flex items-center justify-center"
          >
            {toPersianDigits(two(value))}
          </motion.span>
        </AnimatePresence>
      </div>
      <StepButton label={`کاهش ${label}`} onStep={() => move(-1)}>
        <ChevronDown size={20} />
      </StepButton>
    </div>
  )
}

/** با نگه داشتن، پس از مکثی کوتاه پشتِ سرِ هم جلو می‌رود */
function StepButton({
  label,
  onStep,
  children,
}: {
  label: string
  onStep: () => void
  children: React.ReactNode
}) {
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined)
  const held = useRef(false)
  const step = useRef(onStep)
  useEffect(() => {
    step.current = onStep
  })
  useEffect(() => () => clearTimeout(timer.current), [])

  const stop = () => clearTimeout(timer.current)
  function start() {
    held.current = false
    const repeat = () => {
      held.current = true
      step.current()
      timer.current = setTimeout(repeat, 90)
    }
    timer.current = setTimeout(repeat, 400)
  }

  return (
    <button
      type="button"
      tabIndex={-1}
      aria-label={label}
      onPointerDown={start}
      onPointerUp={stop}
      onPointerLeave={stop}
      onPointerCancel={stop}
      onContextMenu={(event) => event.preventDefault()}
      onClick={() => {
        if (!held.current) onStep()
        held.current = false
      }}
      className="flex h-9 w-16 touch-manipulation items-center justify-center rounded-xl transition-colors hover:bg-(--surface-sunken)"
      style={{ color: 'var(--color-brand-500)' }}
    >
      {children}
    </button>
  )
}
