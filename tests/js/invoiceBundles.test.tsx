import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { InvoiceBundles } from '@/features/billing/reports/InvoiceBundles'
import { renderWithQuery } from './helpers/renderWithQuery'

const api = vi.hoisted(() => vi.fn())
vi.mock('@/shared/lib/api', async (original) => ({ ...(await original<object>()), api }))

const confirmAction = vi.hoisted(() => vi.fn())
vi.mock('@/shared/lib/alert', async (original) => ({
  ...(await original<object>()),
  confirmAction,
}))

const file = (id: number, extra: object = {}) => ({
  id,
  title: `فاکتورهای ماه ${id}`,
  status: 'ready',
  isReady: true,
  count: 24,
  sizeKb: 120,
  error: null,
  createdAt: '۱۴۰۵/۱۰/۰۶ ۱۲:۰۰',
  url: `/reports/bills-bundle/${id}.pdf`,
  ...extra,
})

describe('فاکتور همه‌ی واحدها («جزئیات ۳»، بند ۱۰)', () => {
  beforeEach(() => {
    api.mockReset()
    api.mockResolvedValue({
      documents: [
        file(7),
        file(6, { url: null, status: 'pending' }),
        ...[5, 4, 3, 2].map((id) => file(id)),
      ],
    })
  })

  it('همان بازه‌ی گزارش را می‌سازد و دانلود پیش از نام فایل (سمت راست) می‌آید', async () => {
    renderWithQuery(
      <InvoiceBundles
        filters={{ from: '1405-08', to: '1405-10' }}
        rangeLabel="آبان ۱۴۰۵ تا دی ۱۴۰۵"
      />,
    )
    expect(screen.getByText(/برای آبان ۱۴۰۵ تا دی ۱۴۰۵/)).toBeInTheDocument()

    const link = await screen.findByRole('link', { name: 'دانلود فاکتورهای ماه 7' })
    const title = screen.getByText('فاکتورهای ماه 7')
    expect(link.compareDocumentPosition(title) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    expect(screen.getByText('در حال ساخت')).toBeInTheDocument()

    await userEvent.setup().click(screen.getByRole('button', { name: 'ساخت فایل' }))
    expect(api).toHaveBeenCalledWith(
      '/documents/bills-bundle',
      expect.objectContaining({ method: 'POST', body: { from: '1405-08', to: '1405-10' } }),
    )
  })

  it('«حذف» کنار دانلود فقط همان فایل را می‌برد و می‌پرسد', async () => {
    confirmAction.mockResolvedValue(true)
    renderWithQuery(<InvoiceBundles filters={{ to: '1405-10' }} rangeLabel="دی ۱۴۰۵" />)
    await userEvent
      .setup()
      .click(await screen.findByRole('button', { name: 'حذف فاکتورهای ماه 7' }))
    expect(confirmAction).toHaveBeenCalled()
    expect(api).toHaveBeenCalledWith('/documents/7', expect.objectContaining({ method: 'DELETE' }))
    expect(screen.queryByRole('button', { name: 'حذف فاکتورهای ماه 6' })).not.toBeInTheDocument()
  })

  it('تاریخچه کامل است: بقیه‌ی فایل‌ها با «نمایش همه»', async () => {
    renderWithQuery(<InvoiceBundles filters={{ to: '1405-10' }} rangeLabel="دی ۱۴۰۵" />)
    await userEvent.setup().click(await screen.findByRole('button', { name: /نمایش همه‌ی ۶ فایل/ }))
    expect(screen.getByText('فاکتورهای ماه 2')).toBeInTheDocument()
  })
})
