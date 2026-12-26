import { useEffect, useId, useRef, useState } from 'react'
import { ChevronDown } from 'lucide-react'
import { CheckField } from '@/shared/ui/Field'
import { useClickOutside } from '@/shared/hooks'
import { formatNumber } from '@/shared/lib/format'

interface PickFieldProps {
  label: string
  options: { value: string; label: string }[]
  value: string[]
  onChange: (value: string[]) => void
  error?: string
  disabled?: boolean
}

/**
 * سلکت‌باکسِ چندانتخابی (امکانات، مشاعات). دکمه فهرست را باز می‌کند و هر گزینه یک چک‌باکسِ واقعی است، پس صفحه‌کلید و صفحه‌خوان بی
 * کدِ اضافه کار می‌کنند. فهرست در جریانِ صفحه باز می‌شود، نه شناور: در گوشی زیرِ لبه‌ی فرم نمی‌ماند.
 */
export function PickField({ label, options, value, onChange, error, disabled }: PickFieldProps) {
  const id = useId()
  const [open, setOpen] = useState(false)
  const root = useRef<HTMLDivElement>(null)
  useClickOutside(root, () => setOpen(false))
  useEffect(() => {
    const box = root.current
    if (!open || !box) return
    const onKey = (event: KeyboardEvent) => {
      if (event.key !== 'Escape') return
      setOpen(false)
      box.querySelector('button')?.focus()
    }
    box.addEventListener('keydown', onKey)
    return () => box.removeEventListener('keydown', onKey)
  }, [open])

  const chosen = options.filter((option) => value.includes(option.value))
  const summary =
    chosen.length === 0
      ? 'انتخاب کنید'
      : chosen.length <= 3
        ? chosen.map((option) => option.label).join('، ')
        : `${formatNumber(chosen.length)} مورد انتخاب شده`

  return (
    <div
      ref={root}
      role="group"
      aria-labelledby={`${id}-label`}
      className="flex flex-col gap-1.5 sm:col-span-2"
    >
      <span
        id={`${id}-label`}
        className="text-[13px] font-medium"
        style={{ color: 'var(--text-secondary)' }}
      >
        {label}
      </span>
      <button
        type="button"
        disabled={disabled}
        aria-expanded={open}
        aria-controls={`${id}-list`}
        aria-labelledby={`${id}-label ${id}-value`}
        onClick={() => setOpen((current) => !current)}
        className="field flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-start text-[13.5px]"
      >
        <span
          id={`${id}-value`}
          className="truncate"
          style={chosen.length === 0 ? { color: 'var(--text-tertiary)' } : undefined}
        >
          {summary}
        </span>
        <ChevronDown
          size={16}
          className={`shrink-0 transition-transform ${open ? 'rotate-180' : ''}`}
        />
      </button>
      {open && (
        <div
          id={`${id}-list`}
          role="group"
          aria-labelledby={`${id}-label`}
          className="grid grid-cols-2 gap-x-3 gap-y-2 rounded-xl border p-3 sm:grid-cols-3"
          style={{
            borderColor: 'var(--border-default)',
            backgroundColor: 'var(--surface-raised)',
          }}
        >
          {options.map((option) => (
            <CheckField
              key={option.value}
              label={option.label}
              checked={value.includes(option.value)}
              onChange={(event) =>
                onChange(
                  event.target.checked
                    ? [...value, option.value]
                    : value.filter((item) => item !== option.value),
                )
              }
            />
          ))}
        </div>
      )}
      {error && (
        <p role="alert" className="text-xs" style={{ color: 'var(--color-danger)' }}>
          {error}
        </p>
      )}
    </div>
  )
}
