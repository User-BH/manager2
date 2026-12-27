import { readFileSync } from 'node:fs'
import { render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, Outlet, useLocation } from 'react-router-dom'
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import type { CurrentUser } from '@/shared/types'

/**
 * سه داشبورد، سه روتر — بندِ ۲ ِ فایلِ «بررسی جدید ۲» (مرحلهٔ ۱۰ · فاز ۱۶).
 *
 * هر داشبورد فقط مسیرهای خودش را می‌شناسد؛ مسیرِ داشبوردِ دیگر «دسترسی ندارید» (همان رفتارِ پیشین)، نشانیِ ناشناخته
 * ۴۰۴، و بیرون از نشست ورود. منوی هر نقش دقیقاً از مسیرهای روترِ خودش است. صفحه‌ها و پوسته ساختگی‌اند: موضوع
 * انتخابِ روتر است، نه خودِ صفحه.
 */

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn().mockResolvedValue({ user: null }),
  ApiError: class extends Error {},
}))
const leaveToAuth = vi.fn()
vi.mock('@/shared/lib/leaveToAuth', () => ({ leaveToAuth: () => leaveToAuth() }))
vi.mock('@/shared/layout/DashboardLayout', () => ({
  DashboardLayout: () => (
    <div data-testid="shell">
      <Outlet />
    </div>
  ),
}))
vi.mock('@/features/dashboard/DashboardPage', () => ({ DashboardPage: () => <p>داشبورد</p> }))
vi.mock('@/features/residents/pages', () => ({ ResidentsPage: () => <p>ساکنین</p> }))
vi.mock('@/features/system/PlatformStatsPage', () => ({
  PlatformStatsPage: () => <p>آمار پلتفرم</p>,
}))
vi.mock('@/features/error/ForbiddenPage', () => ({ ForbiddenPage: () => <p>دسترسی ندارید</p> }))
vi.mock('@/features/error/NotFoundPage', () => ({ NotFoundPage: () => <p>یافت نشد</p> }))
vi.mock('@/features/assistant/AssistantDock', () => ({
  AssistantDock: () => <button type="button">دستیار هوشمند ساکنا</button>,
}))

type Modules = {
  AppRouter: (typeof import('@/app/AppRouter'))['AppRouter']
  routes: typeof import('@/app/dashboardRoutes')
  useAuthStore: (typeof import('@/shared/stores/authStore'))['useAuthStore']
}
let m: Modules

// ایمپورتِ سرد یک بار و با بودجه‌ی خودش (همان درسِ ۱۰/۱۵)
beforeAll(async () => {
  const [{ AppRouter }, routes, { useAuthStore }] = await Promise.all([
    import('@/app/AppRouter'),
    import('@/app/dashboardRoutes'),
    import('@/shared/stores/authStore'),
  ])
  m = { AppRouter, routes, useAuthStore }
}, 30_000)

afterEach(() => leaveToAuth.mockClear())

const ROLES: CurrentUser['role'][] = ['owner', 'tenant', 'complex_admin', 'super_admin']

function user(role: CurrentUser['role']): CurrentUser {
  return {
    id: 1,
    name: 'کاربر',
    firstName: 'کاربر',
    lastName: 'آزمون',
    needsName: false,
    phone: '09123456789',
    role,
    roleLabel: role,
    accountState: 'member',
    canWrite: true,
    pendingInvitations: 0,
    memberships: [],
    isAdmin: role === 'super_admin' || role === 'complex_admin',
    isSuperAdmin: role === 'super_admin',
    complex: null,
  }
}

let currentPath = ''
function Where() {
  currentPath = useLocation().pathname
  return null
}

function visit(path: string, who: CurrentUser | null) {
  m.useAuthStore.setState({ user: who, isLoading: false })
  render(
    <MemoryRouter initialEntries={[path]}>
      <m.AppRouter />
      <Where />
    </MemoryRouter>,
  )
}

describe('هر نقش روتر داشبورد خودش را می‌گیرد', () => {
  it('ساکن: مسیر مدیر و ادمین کل «دسترسی ندارید»، نه صفحه', async () => {
    visit('/residents', user('tenant'))
    expect(await screen.findByText('دسترسی ندارید')).toBeInTheDocument()
    expect(currentPath).toBe('/forbidden')
    expect(screen.queryByText('ساکنین')).toBeNull()
  })

  it('مدیر: مسیر مدیریت در پوسته باز است، مسیر سکو نه', async () => {
    visit('/residents', user('complex_admin'))
    expect(await screen.findByText('ساکنین')).toBeInTheDocument()
    expect(screen.getByTestId('shell')).toBeInTheDocument()
  })

  it('مدیر روی مسیر ادمین کل', async () => {
    visit('/system/stats', user('complex_admin'))
    expect(await screen.findByText('دسترسی ندارید')).toBeInTheDocument()
    expect(currentPath).toBe('/forbidden')
  })

  it('ادمین کل: مسیر سکو و مدیریت مجتمع انتخاب‌شده', async () => {
    visit('/system/stats', user('super_admin'))
    expect(await screen.findByText('آمار پلتفرم')).toBeInTheDocument()
  })

  it('آدرس ناشناخته ۴۰۴ است، نه ۴۰۳', async () => {
    visit('/no-such-page', user('owner'))
    expect(await screen.findByText('یافت نشد')).toBeInTheDocument()
    expect(currentPath).toBe('/no-such-page')
  })

  it('دستیار (۱۳/۸) فقط وقتی سرور گفته — نه با نقش و نه برای همه', async () => {
    visit('/residents', user('complex_admin'))
    expect(await screen.findByText('ساکنین')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'دستیار هوشمند ساکنا' })).toBeNull()
  })

  it('دستیار با `user.assistant` سرور بار می‌شود', async () => {
    visit('/residents', { ...user('complex_admin'), assistant: true })
    expect(await screen.findByRole('button', { name: 'دستیار هوشمند ساکنا' })).toBeInTheDocument()
  })

  it('بیرون از نشست، مسیر هر داشبورد به ورود می‌رود', async () => {
    visit('/residents', null)
    await waitFor(() => expect(leaveToAuth).toHaveBeenCalled())
    expect(screen.queryByText('دسترسی ندارید')).toBeNull()
  })
})

describe('مرز ساختاری سه روتر', () => {
  it('روتر واحد هیچ مسیر مدیر یا سکو ندارد؛ روتر مدیر هیچ مسیر سکو', () => {
    const paths = (dashboard: 'unit' | 'manager' | 'platform') =>
      m.routes.DASHBOARD_ROUTES[dashboard].map((route) => route.path)
    const manager = m.routes.MANAGER_ROUTES.map((route) => route.path)
    const platform = m.routes.PLATFORM_ROUTES.map((route) => route.path)

    expect(paths('unit').filter((path) => [...manager, ...platform].includes(path))).toEqual([])
    expect(paths('manager').filter((path) => platform.includes(path))).toEqual([])
    expect(new Set(paths('platform')).size).toBe(paths('platform').length)
  })

  it('هر آیتم منوی واحد در سرور مسیرش در روتر واحد هست، نه فقط در روتر مدیر', () => {
    const php = readFileSync('app/Support/Dashboard/DashboardMenu.php', 'utf8')
    const layout = php.slice(
      php.indexOf('private const UNIT = ['),
      php.indexOf('private const PLATFORM_MENU'),
    )
    const keys = [...layout.matchAll(/'([a-z-]+)'(?=[,\]])/g)].map((match) => match[1])
    const own = m.routes.DASHBOARD_ROUTES.unit.map((route) => route.path.replace(/\/\*$/, ''))
    const missing = keys.filter((key) => {
      const path = new RegExp(`'${key}' => \\[.*'path' => '([^']+)'`).exec(php)?.[1]
      return path !== undefined && !own.includes(path)
    })

    expect(keys.length).toBeGreaterThan(15)
    expect(missing).toEqual([])
  })

  it('نقش زمینه‌ی فعال داشبورد را تعیین می‌کند', () => {
    expect(ROLES.map((role) => m.routes.dashboardFor(role))).toEqual([
      'unit',
      'unit',
      'manager',
      'platform',
    ])
  })
})
