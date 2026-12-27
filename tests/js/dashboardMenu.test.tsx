import { readFileSync } from 'node:fs'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it } from 'vitest'
import { MENU_ICONS, menuSections } from '@/shared/config/dashboardMenu'
import { SidebarSection } from '@/shared/layout/SidebarSection'
import type { ServerMenu } from '@/shared/types'

/**
 * منوی سرور در رابط (مرحلهٔ ۱۶ · فاز ۱). ساختار را `DashboardMenuTest` (PHP) با متنِ اسناد می‌سنجد؛ این‌جا فقط این‌که رابط
 * هر کلید را می‌شناسد و سه وضعیت را درست می‌کشد.
 */
describe('منوی نوار سمت راست از سرور', () => {
  it('هر کلید آیتم سرور آیکون دارد و آیکون بی‌آیتم نمانده', () => {
    const php = readFileSync('app/Support/Dashboard/DashboardMenu.php', 'utf8')
    const block = php.slice(
      php.indexOf('private const ITEMS = ['),
      php.indexOf('private const SECTIONS'),
    )
    const serverKeys = [...block.matchAll(/^\s+'([a-z-]+)' => \[/gm)].map((m) => m[1]).sort()

    expect(serverKeys.length).toBeGreaterThan(40)
    expect(Object.keys(MENU_ICONS).sort()).toEqual(serverKeys)
  })

  it('هر مسیر منوی سرور در روتر داشبورد خودش هست', async () => {
    const { MANAGER_ROUTES, PLATFORM_ROUTES, SHARED_ROUTES } = await import('@/app/dashboardRoutes')
    const php = readFileSync('app/Support/Dashboard/DashboardMenu.php', 'utf8')
    const block = php.slice(
      php.indexOf('private const ITEMS = ['),
      php.indexOf('private const SECTIONS'),
    )
    const own = (routes: { path: string }[]) => routes.map((r) => r.path.replace(/\/\*$/, ''))
    const linked = [...block.matchAll(/^\s+'([a-z-]+)' => \[.*'path' => '([^']+)'/gm)].map(
      ([, key, path]) => ({ key, path }),
    )
    expect(linked.length).toBeGreaterThan(35)
    const missing = linked.filter(({ key, path }) => {
      const routes = key.startsWith('platform-')
        ? [...own(SHARED_ROUTES), ...own(PLATFORM_ROUTES)]
        : [...own(SHARED_ROUTES), ...own(MANAGER_ROUTES)]
      return !routes.includes(path)
    })

    expect(missing).toEqual([])
  })

  it('«به‌زودی» لینک نیست؛ آیتم قفل و آیتم پلن لینک‌اند تا صفحه‌شان دلیل را بگوید', () => {
    const menu: ServerMenu = {
      kind: 'commercial_manager',
      sections: [
        {
          key: 'finance',
          title: 'مالی',
          items: [
            {
              key: 'rent',
              label: 'اجاره‌بها',
              path: null,
              state: 'soon',
              feature: 'rent',
              requiredTier: null,
            },
            {
              key: 'payments',
              label: 'بررسی پرداخت‌ها',
              path: '/payments',
              state: 'blocked',
              feature: 'payment_review',
              requiredTier: null,
            },
            {
              key: 'bills',
              label: 'قبوض و شارژ',
              path: '/bills',
              state: 'open',
              feature: 'bills',
              requiredTier: null,
            },
            {
              key: 'incomes',
              label: 'درآمدها',
              path: '/incomes',
              state: 'locked',
              feature: 'incomes',
              requiredTier: 'حرفه‌ای',
            },
          ],
        },
      ],
    }

    const [section] = menuSections(menu)
    render(
      <MemoryRouter>
        <SidebarSection section={section} collapsed={false} isFirst />
      </MemoryRouter>,
    )

    expect(screen.getByText('مالی')).toBeInTheDocument()
    expect(screen.getByText('اجاره‌بها').closest('a')).toBeNull()
    expect(screen.getByText('به‌زودی')).toBeInTheDocument()
    // «جزئیات ۱»، بندِ ۱۷: کلیک روی آیتمِ قفل صفحه‌ی بلورین با دلیلش را باز می‌کند
    const blocked = screen.getByText('بررسی پرداخت‌ها').closest('[data-state]')
    expect(blocked).toHaveAttribute('data-state', 'blocked')
    expect(blocked).toHaveAttribute('href', '/payments')
    expect(blocked).toHaveAttribute('title', 'بسته')
    expect(screen.getByText('قبوض و شارژ').closest('a')).toHaveAttribute('href', '/bills')
    const locked = screen.getByText('درآمدها').closest('a')
    expect(locked).toHaveAttribute('data-locked', 'true')
    expect(locked).toHaveAttribute('title', 'نیاز به پلن حرفه‌ای')
  })
})
