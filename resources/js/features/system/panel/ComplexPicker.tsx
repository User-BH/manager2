import { useId, useState } from 'react'
import { Check, Search } from 'lucide-react'
import { ListEnd } from '@/shared/ui/Card'
import { SearchInput } from '@/shared/ui/SearchInput'
import { useComplexList } from './useComplexList'

/**
 * انتخابِ یک مجتمع با جستجو («جزئیات ۷»، بندِ ۵): با زیاد شدنِ مجتمع‌ها سلکتِ ساده به کار نمی‌آید. جستجو در سرور است و فهرست با اسکرول کامل می‌شود.
 */
export function ComplexPicker({
  value,
  error,
  onChange,
}: {
  value: string
  error?: string
  onChange: (id: string) => void
}) {
  const labelId = useId()
  const [q, setQ] = useState('')
  const [picked, setPicked] = useState('')
  const list = useComplexList(q)

  return (
    <div className="flex flex-col gap-2">
      <span id={labelId} className="text-xs" style={{ color: 'var(--text-secondary)' }}>
        مجتمع{picked && `: ${picked}`}
      </span>
      <SearchInput placeholder="نام مجتمع را بنویسید…" onSearch={setQ} />
      <div
        role="radiogroup"
        aria-labelledby={labelId}
        aria-invalid={Boolean(error) || undefined}
        className="scrollbar-thin max-h-48 overflow-y-auto rounded-xl border p-1"
        style={{ borderColor: error ? 'var(--color-danger)' : 'var(--border-subtle)' }}
      >
        {list.rows.map((row) => {
          const active = value === String(row.id)
          return (
            <button
              key={row.id}
              type="button"
              role="radio"
              aria-checked={active}
              onClick={() => {
                setPicked(row.name)
                onChange(String(row.id))
              }}
              className="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-right text-small"
              style={{
                color: 'var(--text-primary)',
                fontWeight: active ? 700 : 400,
                backgroundColor: active
                  ? 'color-mix(in srgb, var(--color-brand-500) 12%, transparent)'
                  : undefined,
              }}
            >
              <span>
                {row.name}
                <span className="ms-1.5" style={{ color: 'var(--text-tertiary)' }}>
                  {row.typeLabel}
                </span>
              </span>
              {active && <Check size={15} style={{ color: 'var(--color-brand-600)' }} />}
            </button>
          )
        })}
        {!list.isLoading && list.rows.length === 0 && (
          <p
            className="flex items-center justify-center gap-1.5 py-5 text-small"
            style={{ color: 'var(--text-tertiary)' }}
          >
            <Search size={14} />
            مجتمعی با این نام پیدا نشد.
          </p>
        )}
        <ListEnd sentinel={list.sentinel} loading={list.isLoading || list.isLoadingMore} />
      </div>
      {error && (
        <p role="alert" className="text-tiny" style={{ color: 'var(--color-danger)' }}>
          {error}
        </p>
      )}
    </div>
  )
}
