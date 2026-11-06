import { useState } from 'react'
import { useDocumentTitle } from '@/shared/hooks'
import { NoticesPanel } from './PlatformNoticesPanel'
import { SmsPanel } from './PlatformSmsPanel'

/** اطلاع‌رسانیِ پلتفرم (۱۴/۸): اطلاعیه‌ی رسمی و پیامکِ عمومی */
export function CommunicationsPage() {
  useDocumentTitle('اطلاع‌رسانی')
  const [tab, setTab] = useState<'notices' | 'sms'>('notices')

  return (
    <div className="flex flex-col gap-5">
      <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
        اطلاع‌رسانی
      </h1>
      <div className="flex gap-2" role="group" aria-label="بخش">
        {(
          [
            ['notices', 'اطلاعیه‌ی رسمی'],
            ['sms', 'پیامکِ عمومی'],
          ] as const
        ).map(([value, label]) => (
          <button
            key={value}
            type="button"
            aria-pressed={tab === value}
            onClick={() => setTab(value)}
            className="rounded-full border px-3.5 py-1.5 text-small font-semibold"
            style={{
              borderColor: tab === value ? 'var(--color-brand-500)' : 'var(--border-subtle)',
              color: tab === value ? 'var(--color-brand-500)' : 'var(--text-secondary)',
            }}
          >
            {label}
          </button>
        ))}
      </div>
      {tab === 'notices' ? <NoticesPanel /> : <SmsPanel />}
    </div>
  )
}
