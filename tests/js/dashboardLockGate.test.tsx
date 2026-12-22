import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it } from 'vitest'

import { DashboardLockGate } from '@/shared/layout/DashboardGuards'
import { useAuthStore } from '@/shared/stores/authStore'
import type { CurrentUser, DashboardLockState } from '@/shared/types'

/**
 * قفلِ داشبورد در رابط (۱۶/۱؛ جانشینِ قفلِ واحدِ ۱۴/۱). مرز سرور است (`DashboardLockTest`)؛ این‌جا فقط این‌که صفحه‌ی
 * بسته به‌جای خطاهای ۴۲۳ پیام و راهِ رفعِ همان قفل را نشان می‌دهد و نشانی‌های بازِ سرور باز می‌مانند — رابط هیچ قاعده‌ای
 * از خودش ندارد.
 */
function at(path: string, lock: DashboardLockState | null) {
  useAuthStore.setState({
    user: { id: 1, role: 'owner', lock } as unknown as CurrentUser,
    isLoading: false,
  })
  return render(
    <MemoryRouter initialEntries={[path]}>
      <DashboardLockGate>
        <p>محتوای صفحه</p>
      </DashboardLockGate>
    </MemoryRouter>,
  )
}

const unitLock: DashboardLockState = {
  code: 'unit_info',
  title: 'ابتدا اطلاعاتِ واحد را تکمیل کنید',
  message: 'تا تکمیلِ اطلاعاتِ لازمِ واحد فقط «نمای کلی» باز است. مانده: تعدادِ اتاق.',
  action: { label: 'تکمیلِ اطلاعاتِ واحد', path: '/units/7/information' },
  openPaths: [
    '/profile',
    '/notifications',
    '/tickets',
    '/dashboard',
    '/my-unit',
    '/units/7/information',
  ],
  details: { unitId: 7, missing: ['تعدادِ اتاق'] },
}

describe('DashboardLockGate', () => {
  it('صفحه‌ی بسته بلورین است و پیام و پیوندِ رفعِ قفل را نشان می‌دهد', () => {
    at('/my-bills', unitLock)

    expect(screen.queryByText('محتوای صفحه')).toBeNull()
    expect(screen.getByRole('alert')).toHaveAttribute('data-lock', 'unit_info')
    expect(screen.getByRole('alert')).toHaveTextContent('تعدادِ اتاق')
    expect(screen.getByRole('link', { name: 'تکمیلِ اطلاعاتِ واحد' })).toHaveAttribute(
      'href',
      '/units/7/information',
    )
  })

  it.each(['/dashboard', '/units/7/information', '/profile', '/notifications', '/tickets/3'])(
    '%s باز می‌ماند',
    (path) => {
      at(path, unitLock)
      expect(screen.getByText('محتوای صفحه')).toBeInTheDocument()
    },
  )

  it('پیشوند فقط مرزِ مسیر را باز می‌کند، نه هر نشانیِ هم‌آغاز', () => {
    at('/dashboard-settings', unitLock)
    expect(screen.queryByText('محتوای صفحه')).toBeNull()
  })

  it('قفلِ انقضا برای عضو دکمه‌ای ندارد — تمدید با مدیر است', () => {
    at('/messenger', { ...unitLock, code: 'expired', action: null, openPaths: ['/dashboard'] })
    expect(screen.getByRole('alert')).toHaveAttribute('data-lock', 'expired')
    expect(screen.queryByRole('link')).toBeNull()
  })

  it('بی‌قفل هیچ چیزی نمی‌بندد', () => {
    at('/my-bills', null)
    expect(screen.getByText('محتوای صفحه')).toBeInTheDocument()
  })
})
