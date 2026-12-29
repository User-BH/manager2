import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { globSync, readFileSync } from 'node:fs'
import { installHoverTitles } from '@/shared/lib/hoverTitles'

let remove: () => void
beforeEach(() => {
  remove = installHoverTitles()
})
afterEach(() => remove())

const tip = () => document.querySelector<HTMLElement>('.hover-title')

describe('تولتیپ خود ساکنا به‌جای تولتیپ مرورگر', () => {
  it('title هنگام هاور از عنصر برداشته و در جعبه‌ی خودمان دیده می‌شود، و بعد برمی‌گردد', () => {
    render(
      <>
        <button title="پاک کردن گفت‌وگو">
          <svg />
        </button>
        <p>متن</p>
      </>,
    )
    const button = screen.getByRole('button')
    fireEvent.pointerOver(button.firstElementChild!)
    expect(tip()).toHaveTextContent('پاک کردن گفت‌وگو')
    expect(tip()?.dataset.open).toBe('true')
    expect(button).not.toHaveAttribute('title')
    expect(button).toHaveAccessibleName('پاک کردن گفت‌وگو')

    fireEvent.pointerOver(screen.getByText('متن'))
    expect(tip()?.dataset.open).toBe('false')
    expect(button).toHaveAttribute('title', 'پاک کردن گفت‌وگو')
    expect(button).not.toHaveAttribute('aria-label')
  })

  it('تکه‌ی نمودار با data-tip و لمس هم نوشته دارد', () => {
    render(<div data-testid="slice" data-tip="نظافت: ۱۰۰ ریال" />)
    const slice = screen.getByTestId('slice')
    fireEvent.pointerOver(slice)
    expect(tip()).toHaveTextContent('نظافت: ۱۰۰ ریال')
    fireEvent.keyDown(window, { key: 'Escape' })
    expect(tip()?.dataset.open).toBe('false')
  })

  it('هیچ نموداری <title> بومی SVG ندارد', () => {
    // نامِ بردن از آن در توضیحِ کد (`<title>`) شمرده نمی‌شود
    const native = globSync('resources/js/**/*.tsx').filter((file) =>
      /(?<!`)<title>/.test(readFileSync(file, 'utf8')),
    )
    expect(native).toEqual([])
  })
})
