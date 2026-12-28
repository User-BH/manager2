import { act, fireEvent, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { renderWithQuery } from './helpers/renderWithQuery'

/**
 * ماشین‌حساب فقط با فرمانِ کاربر حساب می‌کند — «چند نکته»، بندِ ۶.
 *
 * `evaluate` جاسوسی می‌شود تا ادعا «محاسبه‌ای اجرا نشد» باشد، نه «چیزی دیده نشد»: پیش از این یک پیش‌نمایشِ زنده با هر
 * نویسه واقعاً حساب می‌کرد و نتیجه را زیرِ عبارت می‌گذاشت.
 */

const calculator =
  await vi.importActual<typeof import('@/shared/lib/calculator')>('@/shared/lib/calculator')
const evaluate = vi.fn(calculator.evaluate)
vi.mock('@/shared/lib/calculator', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/shared/lib/calculator')>()),
  evaluate: (...args: Parameters<typeof calculator.evaluate>) => evaluate(...args),
}))
vi.mock('@/shared/lib/alert', () => ({
  confirmAction: vi.fn(() => Promise.resolve(true)),
  toastSuccess: vi.fn(),
  toastError: vi.fn(),
}))

const { CalculatorPage } = await import('@/features/tools/calculator/CalculatorPage')
const { toPersianDigits } = await import('@/shared/lib/format')

/** عددِ داخلِ ورودی، و محاسبه‌ای که زیرش می‌نشیند */
const value = (input: HTMLElement) => (input as HTMLInputElement).value
const below = () => screen.queryByLabelText('محاسبه‌ی این نتیجه')?.textContent ?? null

beforeEach(() => {
  evaluate.mockClear()
  window.localStorage.clear()
})

function setup() {
  const user = userEvent.setup()
  renderWithQuery(<CalculatorPage />)
  return { user, input: screen.getByLabelText('عبارت ریاضی') }
}

describe('محاسبه فقط با «=» یا Enter', () => {
  it('هنگام تایپ هیچ محاسبه‌ای اجرا و هیچ نتیجه‌ای نشان داده نمی‌شود', async () => {
    const { user, input } = setup()

    await user.type(input, '12*3+4')

    expect(evaluate).not.toHaveBeenCalled()
    expect(below()).toBeNull()

    await user.keyboard('{Enter}')
    expect(evaluate).toHaveBeenCalledTimes(1)
    // نتیجه جای محاسبه را در ورودی می‌گیرد و محاسبه زیرش می‌نشیند («جزئیات ۴»، بندِ ۱۱)
    expect(value(input)).toBe('40')
    expect(below()).toBe('۱۲×۳+۴ =')
  })

  it('دکمه‌ی «=» همان Enter است', async () => {
    const { user, input } = setup()

    await user.type(input, '7*6')
    await user.click(screen.getByRole('button', { name: 'محاسبه' }))

    expect(evaluate).toHaveBeenCalledTimes(1)
    expect(value(input)).toBe('42')
  })

  it('عبارت نامعتبر خطای قابل فهم می‌دهد، نه نتیجه؛ عبارت خالی هیچ کاری نمی‌کند', async () => {
    const { user, input } = setup()

    await user.keyboard('{Enter}')
    expect(evaluate).not.toHaveBeenCalled()

    await user.type(input, '2+{Enter}')
    const message = (() => {
      try {
        calculator.evaluate('2+', 'deg')
        return ''
      } catch (error) {
        return (error as Error).message
      }
    })()
    expect(message).not.toBe('')
    expect(await screen.findByText(message)).toBeInTheDocument()
    // عبارت می‌ماند تا اصلاح شود
    expect(value(input)).toBe('2+')
    expect(below()).toBeNull()
  })

  it('تکرار ناخواسته یک محاسبه است: Enter دوباره، Enter نگه‌داشته، و Enter روی دکمه‌ی «=»', async () => {
    const { user, input } = setup()

    await user.type(input, '5+5{Enter}{Enter}')
    expect(evaluate).toHaveBeenCalledTimes(1)

    // نگه داشتنِ کلید: رویدادهای تکراری
    await user.keyboard('+6')
    expect(value(input)).toBe('10+6')
    await user.keyboard('{Enter>3/}')
    expect(evaluate).toHaveBeenCalledTimes(2)

    // Enter روی دکمه‌ی متمرکزِ «=»: فقط خودِ دکمه
    await user.type(input, '+1')
    const equals = screen.getByRole('button', { name: 'محاسبه' })
    act(() => equals.focus())
    await user.keyboard('{Enter}')
    expect(evaluate).toHaveBeenCalledTimes(3)

    expect(screen.getAllByTitle('بازگرداندن این عبارت به ماشین حساب')).toHaveLength(3)

    // Enter روی دکمه‌ی دیگری (حذف از تاریخچه) با عبارتِ حساب‌نشده: کارِ همان دکمه است، نه یک محاسبه‌ی اضافه
    await user.type(input, '*2')
    const remove = screen.getAllByRole('button', { name: 'حذف این مورد از تاریخچه' })[0]
    fireEvent.keyDown(remove, { key: 'Enter', bubbles: true })
    expect(evaluate).toHaveBeenCalledTimes(3)
  })

  it('ویرایش عبارت نتیجه‌ی قبلی را برمی‌دارد — نتیجه‌ی کهنه زیر عبارت جدید نمی‌ماند', async () => {
    const { user, input } = setup()

    await user.type(input, '9*9{Enter}')
    expect(below()).not.toBeNull()

    // عمل‌گر ادامه‌ی همان نتیجه است
    await user.type(input, '+1')
    expect(value(input)).toBe('81+1')
    expect(below()).toBeNull()
    expect(evaluate).toHaveBeenCalledTimes(1)

    // رقمِ تازه پس از نتیجه محاسبه‌ی تازه است، چه با صفحه‌کلید چه با دکمه
    await user.keyboard('{Enter}')
    await user.type(input, '7')
    expect(value(input)).toBe('7')
    await user.keyboard('{Enter}')
    await user.click(screen.getByRole('button', { name: '3' }))
    expect(value(input)).toBe('3')
  })

  it('بازگرداندن از تاریخچه حالت زاویه‌ی همان محاسبه را هم برمی‌گرداند', async () => {
    const { user, input } = setup()

    await user.type(input, 'sin(30){Enter}')
    expect(value(input)).toBe('0.5')
    // تعویضِ درجه و رادیان همان محاسبه را دوباره حساب می‌کند، نه عددِ داخلِ ورودی را
    await user.click(screen.getByRole('button', { name: 'رادیان' }))
    expect(value(input)).toMatch(/^-0\.98/)
    await user.click(screen.getAllByTitle('بازگرداندن این عبارت به ماشین حساب')[0])

    await waitFor(() =>
      expect(screen.getByRole('button', { name: 'درجه' })).toHaveStyle({ color: '#fff' }),
    )
  })

  it('دکمه‌های حافظه فقط با فرمان خودشان حساب می‌کنند؛ عبارت نامعتبر حافظه را دست نمی‌زند', async () => {
    const { user, input } = setup()

    await user.type(input, '2+')
    await user.click(screen.getByTitle('ذخیره در حافظه'))
    expect(screen.queryByText(/^حافظه:/)).toBeNull()

    await user.type(input, '3')
    expect(evaluate).toHaveBeenCalledTimes(1)
    await user.click(screen.getByTitle('ذخیره در حافظه'))
    expect(await screen.findByText(`حافظه: ${toPersianDigits('5')}`)).toBeInTheDocument()
    // مقدارِ حافظه محاسبه‌ای است که کاربر خواست، نه ردیفِ تاریخچه
    expect(screen.queryAllByTitle('بازگرداندن این عبارت به ماشین حساب')).toHaveLength(0)
  })

  it('دکمه‌های تاریخچه عنوانِ خودشان را دارند، نه عنوان مرورگر', async () => {
    const { user, input } = setup()
    await user.type(input, '6*7{Enter}')

    const use = screen.getByRole('button', { name: 'درج نتیجه در عبارت' })
    expect(use).not.toHaveAttribute('title')
    await user.hover(use)
    expect(await screen.findByRole('tooltip')).toHaveTextContent('درج نتیجه')
    expect(screen.getByRole('button', { name: 'حذف این مورد از تاریخچه' })).not.toHaveAttribute(
      'title',
    )
  })
})
