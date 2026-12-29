import { useState } from 'react'
import { act, fireEvent, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { PhotoPicker } from '@/shared/ui/DocumentPicker'
import { RialField } from '@/shared/ui/Field'
import { TimeField } from '@/shared/ui/JalaliDatePicker'

/** ورودی‌های مشترکِ «جزئیات ۴»: ساعتِ ۲۴ ساعته، مبلغِ فقط‌رقمی و تصویر با پیش‌نمایش */
describe('TimeField', () => {
  function Time() {
    const [value, setValue] = useState('')
    return (
      <>
        <TimeField label="ساعت" value={value} onChange={(e) => setValue(e.target.value)} />
        <output>{value}</output>
      </>
    )
  }
  const shown = () => screen.getByRole('status').textContent

  it.each([
    ['100', '01:00'],
    ['1300', '13:00'],
    ['۹', '09:00'],
    ['8:5', '08:05'],
  ])('نوشتن %s یعنی %s، بی AM و PM', async (typed, expected) => {
    const user = userEvent.setup()
    render(<Time />)
    const input = screen.getByLabelText('ساعت')
    expect(input).toHaveProperty('type', 'text')
    await user.type(input, typed)
    await user.tab()
    expect(shown()).toBe(expected)
  })

  it('با کلیک روی خود ورودی باز می‌شود و ساعت و دقیقه با انتخاب می‌نشیند', async () => {
    const user = userEvent.setup()
    render(<Time />)
    await user.click(screen.getByLabelText('ساعت'))
    await user.click(screen.getByRole('button', { name: 'ساعت ۱۳' }))
    expect(shown()).toBe('13:00')
    expect(screen.getByText('۱ بعدازظهر')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'دقیقه ۳۰' }))
    expect(shown()).toBe('13:30')
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })

  it('گرفتن نوار اسکرول فهرست را نمی‌بندد؛ کلیک بیرون می‌بندد', () => {
    render(<Time />)
    const input = screen.getByLabelText('ساعت')
    act(() => input.focus())
    const dialog = screen.getByRole('dialog')
    fireEvent.mouseDown(dialog.querySelector('.time-column')!)
    fireEvent.blur(input, { relatedTarget: null })
    expect(screen.getByRole('dialog')).toBeInTheDocument()
    fireEvent.mouseUp(document)
    expect(input).toHaveFocus()
    fireEvent.pointerDown(document.body)
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })
})

describe('RialField', () => {
  it('حرف و نماد را نمی‌پذیرد', async () => {
    const change = vi.fn()
    render(<RialField label="مبلغ" amount="1200000" onChange={(e) => change(e.target.value)} />)
    await userEvent.type(screen.getByLabelText('مبلغ'), '۱۲a-٫3!')
    expect(screen.getByLabelText('مبلغ')).toHaveValue('123')
    expect(change).toHaveBeenLastCalledWith('123')
    expect(screen.getByText('۱,۲۰۰,۰۰۰ ریال')).toBeInTheDocument()
  })
})

describe('PhotoPicker', () => {
  beforeEach(() => {
    URL.createObjectURL = vi.fn(() => 'blob:new')
    URL.revokeObjectURL = vi.fn()
  })

  function Photo() {
    const [file, setFile] = useState<File | null>(null)
    return <PhotoPicker label="تصویر نگهبان" file={file} current="/old.jpg" onChange={setFile} />
  }

  it('تصویر تازه همان لحظه جای قبلی می‌نشیند و برگشت دارد', async () => {
    render(<Photo />)
    const image = () => screen.getByRole('img', { name: 'تصویر نگهبان' })
    expect(image()).toHaveAttribute('src', '/old.jpg')
    const input = screen.getByLabelText('عوض کردن تصویر نگهبان')
    fireEvent.change(input, {
      target: { files: [new File(['x'], 'new.png', { type: 'image/png' })] },
    })
    expect(image()).toHaveAttribute('src', 'blob:new')
    await userEvent.click(screen.getByRole('button', { name: 'همان تصویر قبلی' }))
    expect(image()).toHaveAttribute('src', '/old.jpg')
  })
})
