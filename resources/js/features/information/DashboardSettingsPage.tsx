import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, Loader2, Save } from 'lucide-react'
import { api } from '@/shared/lib/api'
import { alertError, toastSuccess } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { themeAttributes, useAuthStore } from '@/shared/stores/authStore'
import type { DashboardThemes, SurfaceTheme } from '@/shared/types'
import { Card } from '@/shared/ui/Card'
import { CheckField } from '@/shared/ui/Field'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'

interface Named {
  key: string
  label: string
}

interface Widget extends Named {
  visible: boolean
}

interface Preferences {
  widgets: Widget[]
  themes: DashboardThemes
  surfaces: (Named & { key: keyof DashboardThemes })[]
  accents: Named[]
  backgrounds: Named[]
}

/**
 * «تنظیمات داشبورد» (سندها: «تعیین این که در داشبورد چه چیزهایی نشان داده شود و جای هر کدام» و «تم و رنگِ کل داشبورد،
 * تقویم، پیام‌رسان و دستیار»؛ مرحلهٔ ۱۶ · فاز ۵). برای خودِ حساب و همین نوع داشبورد.
 */
export function DashboardSettingsPage() {
  useDocumentTitle('تنظیمات داشبورد')
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.dashboardPreferences(),
    queryFn: ({ signal }) => api<Preferences>('/dashboard/preferences', { signal }),
  })

  if (isLoading) return <FormSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  return <SettingsForm data={data} />
}

function SettingsForm({ data }: { data: Preferences }) {
  const client = useQueryClient()
  const refresh = useAuthStore((state) => state.refresh)
  const [widgets, setWidgets] = useState(data.widgets)
  const [themes, setThemes] = useState(data.themes)
  const [saving, setSaving] = useState(false)

  function move(index: number, step: number) {
    setWidgets((current) => {
      const next = [...current]
      next.splice(index + step, 0, ...next.splice(index, 1))
      return next
    })
  }

  async function save() {
    setSaving(true)
    try {
      const answer = await api<{ message: string }>('/dashboard/preferences', {
        method: 'PUT',
        body: { widgets: widgets.map(({ key, visible }) => ({ key, visible })), themes },
      })
      await Promise.all([
        client.invalidateQueries({ queryKey: queryKeys.dashboard.all() }),
        client.invalidateQueries({ queryKey: queryKeys.dashboardPreferences() }),
        refresh(),
      ])
      toastSuccess(answer.message)
    } catch (err) {
      alertError(err, 'ذخیره نشد.')
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="mx-auto flex w-full max-w-4xl flex-col gap-5">
      <h1 className="text-xl font-extrabold" style={{ color: 'var(--text-primary)' }}>
        تنظیمات داشبورد
      </h1>

      <Card title="نماهای داشبورد" subtitle="چه چیزی دیده شود و به چه ترتیبی">
        <ol className="flex flex-col gap-2">
          {widgets.map((widget, index) => (
            <li
              key={widget.key}
              className="flex items-center justify-between gap-3 rounded-xl px-3 py-1.5"
              style={{ backgroundColor: 'var(--surface-sunken)' }}
            >
              <CheckField
                label={widget.label}
                checked={widget.visible}
                onChange={(event) => {
                  const visible = event.target.checked
                  setWidgets((current) =>
                    current.map((w) => (w.key === widget.key ? { ...w, visible } : w)),
                  )
                }}
              />
              <span className="flex shrink-0 gap-1">
                <button
                  type="button"
                  aria-label={`بالا بردن ${widget.label}`}
                  disabled={index === 0}
                  className="flex h-9 w-9 items-center justify-center rounded-full disabled:opacity-30"
                  onClick={() => move(index, -1)}
                >
                  <ArrowUp size={16} />
                </button>
                <button
                  type="button"
                  aria-label={`پایین بردن ${widget.label}`}
                  disabled={index === widgets.length - 1}
                  className="flex h-9 w-9 items-center justify-center rounded-full disabled:opacity-30"
                  onClick={() => move(index, 1)}
                >
                  <ArrowDown size={16} />
                </button>
              </span>
            </li>
          ))}
        </ol>
      </Card>

      <Card title="تم و رنگ" subtitle="حالتِ روشن و تاریک همان دکمه‌ی نوارِ بالا است">
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          {data.surfaces.map((surface) => (
            <ThemePicker
              key={surface.key}
              label={surface.label}
              theme={themes[surface.key]}
              accents={data.accents}
              backgrounds={data.backgrounds}
              onChange={(theme) => setThemes((current) => ({ ...current, [surface.key]: theme }))}
            />
          ))}
        </div>
      </Card>

      <button
        type="button"
        onClick={() => void save()}
        disabled={saving}
        className="flex items-center justify-center gap-1.5 self-end rounded-xl px-5 py-2.5 text-sm font-bold text-white disabled:opacity-60 max-sm:w-full"
        style={{ backgroundColor: 'var(--color-brand-500)' }}
      >
        {saving ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
        ذخیره تنظیمات
      </button>
    </div>
  )
}

interface ThemePickerProps {
  label: string
  theme: SurfaceTheme
  accents: Named[]
  backgrounds: Named[]
  onChange: (theme: SurfaceTheme) => void
}

/** کادرِ هر سطح با همان تمِ انتخاب‌شده رنگ می‌شود، پس پیش‌نمایش پیش از ذخیره دیده می‌شود */
function ThemePicker({ label, theme, accents, backgrounds, onChange }: ThemePickerProps) {
  return (
    <fieldset
      {...themeAttributes(theme)}
      className="dashboard-surface flex min-w-0 flex-col gap-3 rounded-2xl border p-3"
      style={{ borderColor: 'var(--color-brand-500)' }}
    >
      <legend className="px-2 text-sm font-bold" style={{ color: 'var(--color-brand-500)' }}>
        {label}
      </legend>
      <div role="radiogroup" aria-label={`رنگ ${label}`} className="flex flex-wrap gap-1.5">
        {accents.map((accent) => (
          <button
            key={accent.key}
            type="button"
            role="radio"
            aria-checked={theme.accent === accent.key}
            aria-label={accent.label}
            title={accent.label}
            data-accent={accent.key}
            onClick={() => onChange({ ...theme, accent: accent.key })}
            className="h-9 w-9 rounded-full border-4"
            style={{
              backgroundColor: 'var(--color-brand-500)',
              borderColor:
                theme.accent === accent.key ? 'var(--text-primary)' : 'var(--surface-base)',
            }}
          />
        ))}
      </div>
      <div role="radiogroup" aria-label={`پس‌زمینه ${label}`} className="flex gap-2">
        {backgrounds.map((background) => (
          <button
            key={background.key}
            type="button"
            role="radio"
            aria-checked={theme.background === background.key}
            onClick={() => onChange({ ...theme, background: background.key })}
            className="rounded-xl border px-3 py-1.5 text-xs font-semibold"
            style={{
              borderColor:
                theme.background === background.key
                  ? 'var(--color-brand-500)'
                  : 'var(--border-default)',
              color: 'var(--text-primary)',
            }}
          >
            {background.label}
          </button>
        ))}
      </div>
    </fieldset>
  )
}
