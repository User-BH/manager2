import { render, renderHook, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it } from 'vitest'

import { useEntitlement } from '@/shared/hooks/useEntitlement'
import { useAuthStore } from '@/shared/stores/authStore'
import { UpgradeNotice } from '@/shared/ui/UpgradeNotice'
import type { CurrentUser } from '@/shared/types'

/**
 * قابلیتِ پلن در رابط (مرحلهٔ ۱۴/۱). سرور مرز است (`EntitlementTest`)؛ این‌جا فقط این‌که رابط همان کلیدهای `/me` را
 * می‌خواند و پاسخِ کهنه‌ی بی‌کلید رابط را تکه‌تکه خالی نمی‌کند.
 */
function withEntitlements(entitlements: string[] | undefined) {
  useAuthStore.setState({
    user: { id: 1, role: 'complex_admin', entitlements } as unknown as CurrentUser,
    isLoading: false,
  })
}

describe('useEntitlement', () => {
  beforeEach(() => withEntitlements(undefined))

  it('کلیدِ آمده از سرور باز است و نیامده بسته', () => {
    withEntitlements(['residents', 'calendar_reminders'])

    expect(renderHook(() => useEntitlement('calendar_reminders')).result.current).toBe(true)
    expect(renderHook(() => useEntitlement('ai_assistant')).result.current).toBe(false)
  })

  it('فهرستِ خالی یعنی «ندارد»، نه «نمی‌دانم»', () => {
    withEntitlements([])

    expect(renderHook(() => useEntitlement('incomes')).result.current).toBe(false)
  })

  it('پاسخِ پیش از ۱۴/۱ (بی کلید) چیزی را پنهان نمی‌کند؛ سرور با ۴۰۲ جواب می‌دهد', () => {
    expect(renderHook(() => useEntitlement('excel_reports')).result.current).toBe(true)
  })
})

describe('UpgradeNotice', () => {
  it('پلنِ لازم را می‌گوید و فقط به مدیر راهِ خرید می‌دهد', () => {
    const { rerender } = render(
      <MemoryRouter>
        <UpgradeNotice feature="excel_reports" label="خروجیِ Excel" />
      </MemoryRouter>,
    )

    expect(screen.getByRole('note')).toHaveTextContent('پلنِ پیشرفته')
    expect(screen.queryByRole('link', { name: 'دیدنِ پلن‌ها' })).toBeNull()

    rerender(
      <MemoryRouter>
        <UpgradeNotice feature="calendar_reminders" label="تقویم" canUpgrade />
      </MemoryRouter>,
    )
    expect(screen.getByRole('note')).toHaveTextContent('پلنِ حرفه‌ای')
    expect(screen.getByRole('link', { name: 'دیدنِ پلن‌ها' })).toHaveAttribute('href', '/account')
  })
})
