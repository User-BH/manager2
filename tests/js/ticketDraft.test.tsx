import { fireEvent, render, screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { NewTicketModal } from '@/features/support/tickets/NewTicketModal'

/** پیش‌نویسِ تیکت (۱۵/۶؛ سندِ داشبوردِ اولیه ۲.۳): بستن و باز کردنِ دوباره متنِ نیمه‌کاره را پاک نمی‌کند */

vi.mock('@/shared/lib/api', () => ({ api: vi.fn(), ApiError: class extends Error {} }))

const TOPICS = [{ value: 'account', label: 'حساب کاربری' }]

describe('پیش‌نویسِ تیکت', () => {
  beforeEach(() => sessionStorage.clear())

  it('عنوان و متنِ نیمه‌کاره پس از بستن و باز کردن می‌مانند', () => {
    const first = render(<NewTicketModal topics={TOPICS} onClose={vi.fn()} onCreated={vi.fn()} />)
    fireEvent.change(screen.getByLabelText('عنوان'), { target: { value: 'ورود ممکن نیست' } })
    first.unmount()

    render(<NewTicketModal topics={TOPICS} onClose={vi.fn()} onCreated={vi.fn()} />)
    expect(screen.getByLabelText('عنوان')).toHaveValue('ورود ممکن نیست')
  })
})
