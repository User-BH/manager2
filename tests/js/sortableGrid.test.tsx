import { useState } from 'react'
import { act, fireEvent, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { SortableGrid } from '@/shared/ui/SortableGrid'
import { splitToast } from '@/shared/lib/alert'

/**
 * جابه‌جاییِ کارت‌های داشبورد («جزئیات ۱»، بندِ ۱). jsdom چیدمان ندارد؛ این‌جا هر کارت یک خانه‌ی ۱۰۰×۱۰۰ در یک ستون می‌گیرد. کشیدنِ
 * واقعی با اندازه‌های ناهم‌سان و لمس در `dashboard-arrange.spec.ts` است.
 */
const KEYS = ['a', 'b', 'c']

beforeEach(() => {
  const place = (el: HTMLElement) =>
    Array.from(el.parentElement?.children ?? [])
      .filter((c) => c.hasAttribute('data-tile'))
      .indexOf(el)
  vi.spyOn(HTMLElement.prototype, 'offsetTop', 'get').mockImplementation(function (
    this: HTMLElement,
  ) {
    return Math.max(0, place(this)) * 100
  })
  vi.spyOn(HTMLElement.prototype, 'offsetHeight', 'get').mockReturnValue(100)
  vi.spyOn(HTMLElement.prototype, 'offsetWidth', 'get').mockReturnValue(100)
})
afterEach(() => {
  vi.restoreAllMocks()
  vi.useRealTimers()
})

function Board({ onReorder }: { onReorder: ((keys: string[]) => void) | null }) {
  const [keys, setKeys] = useState(KEYS)
  return (
    <SortableGrid
      label="کارت‌ها"
      className="grid"
      items={keys.map((key) => ({ key, label: key, node: <a href={`#${key}`}>{key}</a> }))}
      onReorder={
        onReorder &&
        ((next) => {
          setKeys(next)
          onReorder(next)
        })
      }
    />
  )
}

const order = () => screen.getAllByRole('listitem').map((el) => el.dataset.tile)
const mouse = { pointerType: 'mouse', isPrimary: true, button: 0 }

describe('SortableGrid', () => {
  it('کشیدن با موس کارت را به جای تازه می‌برد و یک بار ذخیره می‌کند', () => {
    const save = vi.fn()
    render(<Board onReorder={save} />)

    fireEvent.pointerDown(screen.getByText('a'), { ...mouse, clientX: 50, clientY: 50 })
    fireEvent.pointerMove(window, { ...mouse, clientX: 50, clientY: 53 })
    expect(order()).toEqual(KEYS)
    fireEvent.pointerMove(window, { ...mouse, clientX: 50, clientY: 150 })
    expect(order()).toEqual(['b', 'a', 'c'])
    fireEvent.pointerMove(window, { ...mouse, clientX: 50, clientY: 250 })
    expect(order()).toEqual(['b', 'c', 'a'])
    expect(save).not.toHaveBeenCalled()
    fireEvent.pointerUp(window, mouse)
    expect(save).toHaveBeenCalledExactlyOnceWith(['b', 'c', 'a'])
  })

  it('Escape جابه‌جایی را برمی‌گرداند و کلیکِ ساده چیزی را نمی‌برد', () => {
    const save = vi.fn()
    render(<Board onReorder={save} />)
    fireEvent.pointerDown(screen.getByText('a'), { ...mouse, clientX: 50, clientY: 50 })
    fireEvent.pointerMove(window, { ...mouse, clientX: 50, clientY: 150 })
    fireEvent.keyDown(window, { key: 'Escape' })
    expect(order()).toEqual(KEYS)

    fireEvent.pointerDown(screen.getByText('a'), { ...mouse, clientX: 50, clientY: 50 })
    fireEvent.pointerUp(window, mouse)
    expect(save).not.toHaveBeenCalled()
  })

  it('روی گوشی فقط پس از نگه‌داشتن: حرکتِ زودهنگام اسکرول است', () => {
    vi.useFakeTimers()
    const save = vi.fn()
    const touch = { pointerType: 'touch', isPrimary: true, button: 0 }
    render(<Board onReorder={save} />)

    fireEvent.pointerDown(screen.getByText('a'), { ...touch, clientX: 50, clientY: 50 })
    fireEvent.pointerMove(window, { ...touch, clientX: 50, clientY: 150 })
    act(() => {
      vi.advanceTimersByTime(500)
    })
    fireEvent.pointerUp(window, touch)
    expect(order()).toEqual(KEYS)

    fireEvent.pointerDown(screen.getByText('a'), { ...touch, clientX: 50, clientY: 50 })
    act(() => {
      vi.advanceTimersByTime(400)
    })
    fireEvent.pointerMove(window, { ...touch, clientX: 50, clientY: 150 })
    fireEvent.pointerUp(window, touch)
    expect(save).toHaveBeenCalledExactlyOnceWith(['b', 'a', 'c'])
  })

  it('با صفحه‌کلید هم می‌شود و چینشِ بسته دستگیره ندارد', async () => {
    const save = vi.fn()
    const { unmount } = render(<Board onReorder={save} />)
    screen.getByRole('button', { name: 'جابه‌جا کردن b' }).focus()
    await userEvent.keyboard('{ArrowUp}')
    expect(order()).toEqual(['b', 'a', 'c'])
    expect(screen.getByText('b به جای ۱ رفت.')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'جابه‌جا کردن b' })).toHaveFocus()
    unmount()

    render(<Board onReorder={null} />)
    expect(screen.queryByRole('button')).toBeNull()
  })
})

describe('پیام‌های کوتاهِ گوشه‌ی صفحه («جزئیات ۱»، بندِ ۲۱)', () => {
  it('پیام بلند جمله‌ی اول را درشت و بقیه را زیرش می‌آورد', () => {
    expect(splitToast('ذخیره شد.')).toEqual({ title: 'ذخیره شد.' })
    expect(splitToast('شماره حساب تغییر کرد. همه‌ی دستگاه‌های دیگر از حساب خارج شدند.')).toEqual({
      title: 'شماره حساب تغییر کرد.',
      text: 'همه‌ی دستگاه‌های دیگر از حساب خارج شدند.',
    })
  })
})
