import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it } from 'vitest'

import { UnitCompletionGate } from '@/shared/layout/UnitCompletionGate'
import { useAuthStore } from '@/shared/stores/authStore'
import type { CurrentUser } from '@/shared/types'

/**
 * قفلِ واحدِ ناقص در رابط (۱۴/۱، د-۵). مرز سرور است (`CompletionLockTest`)؛ این‌جا فقط این‌که صفحه‌ی بسته به‌جای خطاهای
 * ۴۲۳ پیامِ روشن و راهِ فرم را نشان می‌دهد و استثناهای ۱۵.۱ باز می‌مانند.
 */
function at(path: string, completion: CurrentUser['completion']) {
  useAuthStore.setState({
    user: { id: 1, role: 'owner', completion } as unknown as CurrentUser,
    isLoading: false,
  })
  return render(
    <MemoryRouter initialEntries={[path]}>
      <UnitCompletionGate>
        <p>محتوای صفحه</p>
      </UnitCompletionGate>
    </MemoryRouter>,
  )
}

describe('UnitCompletionGate', () => {
  const incomplete = { unitId: 7, missing: ['تعدادِ اتاق'], complexMissing: [] }

  it('صفحه‌ی بسته پیام و پیوندِ فرمِ همان واحد را نشان می‌دهد', () => {
    at('/my-bills', incomplete)

    expect(screen.queryByText('محتوای صفحه')).toBeNull()
    expect(screen.getByRole('alert')).toHaveTextContent('تعدادِ اتاق')
    expect(screen.getByRole('link', { name: 'تکمیلِ اطلاعاتِ واحد' })).toHaveAttribute(
      'href',
      '/units/7/information',
    )
  })

  it.each(['/dashboard', '/units/7/information', '/profile', '/notifications'])(
    '%s باز می‌ماند',
    (path) => {
      at(path, incomplete)
      expect(screen.getByText('محتوای صفحه')).toBeInTheDocument()
    },
  )

  it('واحدِ کامل یا مدیر هیچ قفلی نمی‌بیند', () => {
    at('/my-bills', { unitId: null, missing: [], complexMissing: ['استان'] })
    expect(screen.getByText('محتوای صفحه')).toBeInTheDocument()
  })
})
