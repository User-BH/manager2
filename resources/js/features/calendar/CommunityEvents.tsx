import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Repeat } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { queryKeys } from '@/shared/lib/queryKeys'
import { faTime } from './ReminderForm'

export interface CommunityEvent {
  id: string
  kind: 'service' | 'shift'
  date: string
  time: string
  title: string
  subtitle: string | null
  url: string
}

/** برنامه‌ی مشترکِ مجتمع در بازه (۱۴/۶؛ سندِ واحد ۶۳ و ۶۹) — هر پلن؛ سرور فقط سرویس‌های فعال و شیفت‌های برقرار را می‌دهد */
export function useCommunityEvents(from: string, to: string) {
  return useQuery({
    queryKey: queryKeys.operations.calendar(from, to),
    queryFn: ({ signal }) =>
      api<{ data: CommunityEvent[] }>(`/community-calendar?from=${from}&to=${to}`, { signal }),
  })
}

/** رویدادهای روزِ برگزیده، با پیوند به صفحه‌ی همان سرویس یا نگهبانی */
export function CommunityDayEvents({ events }: { events: CommunityEvent[] }) {
  if (events.length === 0) return null

  return (
    <ul className="flex flex-col gap-2" aria-label="برنامه‌ی مجتمع">
      {events.map((event) => (
        <li key={event.id}>
          <Link
            to={event.url}
            className="flex flex-col gap-1 rounded-xl border p-3"
            style={{
              borderColor: 'var(--border-subtle)',
              backgroundColor: 'var(--surface-sunken)',
            }}
          >
            <span
              className="flex items-center gap-1.5 text-sm font-bold"
              style={{ color: 'var(--text-primary)' }}
            >
              <Repeat size={13} aria-hidden="true" />
              {event.title}
            </span>
            <span className="text-small" style={{ color: 'var(--text-tertiary)' }}>
              ساعتِ {faTime(event.time)}
              {event.subtitle && ` · ${event.subtitle}`}
            </span>
          </Link>
        </li>
      ))}
    </ul>
  )
}
