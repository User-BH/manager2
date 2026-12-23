import { Check, Circle } from 'lucide-react'
import { PASSWORD_RULES } from './emailLoginSchema'

const LEVELS = [
  { label: 'خیلی ضعیف', color: 'var(--color-danger)' },
  { label: 'ضعیف', color: 'var(--color-danger)' },
  { label: 'ضعیف', color: 'var(--color-danger)' },
  { label: 'متوسط', color: 'var(--state-warning)' },
  { label: 'تقریباً قوی', color: 'var(--state-warning)' },
  { label: 'قوی', color: 'var(--state-success)' },
]

/**
 * نشانگرِ قدرتِ رمز (سند: «حتماً به کاربر نشان داده شود که رمزِ قوی لازم است»). از همان `PASSWORD_RULES` که فرم و سرور
 * می‌سنجند؛ «قوی» یعنی پذیرفته می‌شود، نه کمتر.
 */
export function PasswordStrength({ value }: { value: string }) {
  const passed = PASSWORD_RULES.filter((rule) => rule.test(value)).length
  const level = LEVELS[value === '' ? 0 : passed]

  return (
    <div className="flex flex-col gap-2 text-xs" style={{ color: 'var(--text-tertiary)' }}>
      <div className="flex items-center gap-3">
        <div
          role="meter"
          aria-label="قدرتِ رمز"
          aria-valuemin={0}
          aria-valuemax={PASSWORD_RULES.length}
          aria-valuenow={value === '' ? 0 : passed}
          aria-valuetext={value === '' ? 'رمزی نوشته نشده' : level.label}
          className="flex flex-1 gap-1"
        >
          {PASSWORD_RULES.map((rule, i) => (
            <span
              key={rule.label}
              className="h-1.5 flex-1 rounded-full transition-colors"
              style={{
                backgroundColor: value !== '' && i < passed ? level.color : 'var(--border-default)',
              }}
            />
          ))}
        </div>
        {value !== '' && (
          <span className="font-bold" style={{ color: level.color }}>
            {level.label}
          </span>
        )}
      </div>
      <ul className="flex flex-wrap gap-x-4 gap-y-1">
        {PASSWORD_RULES.map((rule) => {
          const ok = rule.test(value)
          return (
            <li
              key={rule.label}
              className="flex items-center gap-1"
              style={{ color: ok ? 'var(--state-success)' : undefined }}
            >
              {ok ? <Check size={12} aria-hidden /> : <Circle size={8} aria-hidden />}
              {rule.label}
            </li>
          )
        })}
      </ul>
    </div>
  )
}
