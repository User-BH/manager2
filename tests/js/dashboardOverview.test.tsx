import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { OverviewCards } from '@/features/dashboard/components/OverviewCards'
import { api } from '@/shared/lib/api'
import { visibleSections } from '@/shared/config/navigation'

/** کارت‌های نمای کلی و منوی واحد (۱۴/۱۱؛ سندِ مدیر ۳.۴، سندِ واحد ۶ و ۹) */

vi.mock('@/shared/lib/api', () => ({ api: vi.fn(), ApiError: class extends Error {} }))

function show() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <OverviewCards />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

const base = { to: null, message: null, lines: [], items: [] }

describe('کارت‌های نمای کلی', () => {
  beforeEach(() => vi.mocked(api).mockReset())

  it('هر حالتِ کارت متنِ سرور را نشان می‌دهد و بی مجوز پیوند ندارد', async () => {
    vi.mocked(api).mockResolvedValue({
      locked: false,
      cards: [
        {
          ...base,
          key: 'payments',
          title: 'بررسی پرداخت‌ها',
          state: 'ready',
          to: '/payments',
          lines: [{ label: 'در انتظارِ بررسی', value: '۳' }],
        },
        { ...base, key: 'sms', title: 'پیامک', state: 'denied', message: 'دسترسی ندارید' },
        {
          ...base,
          key: 'fund',
          title: 'صندوق',
          state: 'plan',
          to: '/account',
          message: 'در پلن نیست',
        },
        {
          ...base,
          key: 'info',
          title: 'اطلاعات',
          state: 'setup',
          to: '/settings',
          message: 'ناقص است',
        },
        { ...base, key: 'bills', title: 'قبوض', state: 'failed', message: 'بارگذاری نشد' },
      ],
    })
    show()

    const payments = await screen.findByRole('link', { name: 'بررسی پرداخت‌ها' })
    expect(payments.getAttribute('href')).toBe('/payments')
    expect(screen.getByText('۳')).toBeTruthy()

    const denied = screen.getByText('پیامک').closest('article') as HTMLElement
    expect(within(denied).getByText('دسترسی ندارید')).toBeTruthy()
    expect(within(denied).queryByRole('link')).toBeNull()

    const failed = screen.getByText('قبوض').closest('article') as HTMLElement
    expect(failed.getAttribute('data-state')).toBe('failed')
    expect(failed.textContent).not.toContain('۰')
    expect(screen.getByRole('link', { name: 'صندوق' }).getAttribute('href')).toBe('/account')
  })

  it('پیوندِ ردیف و آیتم جدا از پیوندِ کارت است و نمودار از سرور می‌آید', async () => {
    vi.mocked(api).mockResolvedValue({
      locked: false,
      cards: [
        {
          ...base,
          key: 'incidents',
          title: 'حوادث',
          state: 'ready',
          to: '/incidents',
          lines: [{ label: 'جدید', value: '۱', to: '/incidents?status=registered' }],
          items: [{ title: 'نشتی', meta: 'ثبت‌شده', to: '/incidents/9' }],
          bars: [{ label: 'هزینه', value: 10, tone: 'warning' }],
        },
      ],
    })
    show()

    expect((await screen.findByRole('link', { name: 'جدید' })).getAttribute('href')).toBe(
      '/incidents?status=registered',
    )
    expect(screen.getByRole('link', { name: 'نشتی' }).getAttribute('href')).toBe('/incidents/9')
  })

  it('قفلِ واحدِ ناقص بخشی نمی‌سازد و خطای درخواست صفر نمی‌شود', async () => {
    vi.mocked(api).mockResolvedValueOnce({ locked: true, cards: [] })
    const { container, unmount } = show()
    await vi.waitFor(() => expect(api).toHaveBeenCalled())
    await vi.waitFor(() => expect(container.querySelector('section')).toBeNull())
    unmount()

    vi.mocked(api).mockRejectedValueOnce(new Error('خطا'))
    show()
    expect(await screen.findByRole('button', { name: /تلاش/ })).toBeTruthy()
  })
})

describe('منوی واحد', () => {
  it('چهار گروهِ سند با مقصدهای تازه؛ بی مسیرِ مدیر و بی کیف', () => {
    const sections = visibleSections('tenant')
    expect(sections.map((section) => section.title)).toEqual([
      'نمای کلی',
      'مدیریت',
      'عمومی',
      'تنظیمات',
    ])

    const paths = sections.map((section) => section.items.map((item) => item.path))
    expect(paths[0]).toEqual(['/dashboard', '/my-unit', '/phone-book', '/community-managers'])
    expect(paths[1]).toContain('/my-bills')
    expect(paths[3]).toEqual(['/unit-export', '/tickets'])

    const all = paths.flat()
    expect(new Set(all).size).toBe(all.length)
    for (const hidden of ['/wallet', '/units', '/managers', '/bills'])
      expect(all).not.toContain(hidden)
  })

  it('منوی مدیر همان ساختارِ قبلی است و مقصدهای واحد را نمی‌گیرد', () => {
    const paths = visibleSections('complex_admin').flatMap((s) => s.items.map((item) => item.path))
    expect(paths).toContain('/fund')
    expect(paths).not.toContain('/my-unit')
    expect(paths).not.toContain('/unit-export')
  })
})
