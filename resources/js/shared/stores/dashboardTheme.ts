import { useEffect } from 'react'
import type { DashboardThemes, SurfaceTheme } from '@/shared/types'

/**
 * تمِ «تنظیمات داشبورد» (مرحلهٔ ۱۶ · فاز ۵). رنگ‌ها در `app.css` با `[data-accent]` ‌اند؛ این‌جا فقط صفت گذاشته می‌شود.
 * روشن و تاریک چیزِ دیگری است و همان دکمه‌ی نوارِ بالا می‌ماند (`themeStore`).
 */
export function themeAttributes(theme: SurfaceTheme | undefined) {
  return theme ? { 'data-accent': theme.accent, 'data-backdrop': theme.background } : {}
}

export function surfaceTheme(themes: DashboardThemes | undefined, pathname: string) {
  if (!themes) return {}
  if (pathname.startsWith('/calendar')) return themeAttributes(themes.calendar)
  if (pathname.startsWith('/messenger')) return themeAttributes(themes.messenger)
  return themeAttributes(themes.dashboard)
}

/** روی خودِ سند، تا پنجره‌ها و منوهایی که بیرون از پوسته رندر می‌شوند هم همان رنگ باشند؛ با ترکِ داشبورد برمی‌گردد */
export function useDashboardTheme(theme: SurfaceTheme | undefined): void {
  const accent = theme?.accent
  const background = theme?.background

  useEffect(() => {
    const root = document.documentElement
    if (!accent || !background) return
    root.dataset.accent = accent
    root.dataset.backdrop = background
    return () => {
      delete root.dataset.accent
      delete root.dataset.backdrop
    }
  }, [accent, background])
}
