import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { SettlementAccountCard } from '@/features/settings/SettlementAccountCard'

/**
 * حسابِ بانکیِ تسهیم در تنظیماتِ مدیر (۲۰۲۶-۱۰-۳۱).
 *
 * رابط فقط نشان می‌دهد و می‌فرستد: وضعیتِ بررسی، اینکه درگاهِ قبض چرا بسته است، و شبای یکدست‌شده. قاعده‌ها (رقمِ
 * کنترل، تأییدِ دوباره، بازگشت به «در انتظار») در سرور است (`SamanSplitGatewayTest`).
 */

const state = vi.hoisted(() => ({
  response: {},
  sent: [] as { path: string; body: unknown }[],
}))

vi.mock('@/shared/lib/api', () => ({
  api: vi.fn((path: string, options?: { method?: string; body?: unknown }) => {
    if (options?.method === 'PUT') {
      state.sent.push({ path, body: options.body })
      return Promise.resolve({ message: 'حسابِ بانکی برای بررسی ثبت شد.' })
    }
    return Promise.resolve(state.response)
  }),
  ApiError: class extends Error {
    errors: Record<string, string[]> = {}
  },
}))

function mount() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <SettlementAccountCard />
    </QueryClientProvider>,
  )
}

describe('حسابِ بانکیِ تسهیم', () => {
  beforeEach(() => {
    state.sent = []
  })

  it('بی حساب: دلیلِ بسته‌بودنِ درگاه را همان‌طور که سرور گفته نشان می‌دهد', async () => {
    state.response = {
      account: null,
      onlineBills: {
        enabled: false,
        blocker: 'حسابِ بانکیِ مجتمع هنوز برای تسهیم تأیید نشده است.',
        sandbox: false,
      },
    }
    mount()

    expect(
      await screen.findByText('حسابِ بانکیِ مجتمع هنوز برای تسهیم تأیید نشده است.'),
    ).toBeTruthy()
    expect(screen.getByLabelText<HTMLInputElement>('شماره‌ی شبا').value).toBe('')
  })

  it('شبای فارسی و فاصله‌دار یکدست فرستاده می‌شود و پیامِ «در انتظارِ بررسی» می‌آید', async () => {
    state.response = {
      account: null,
      onlineBills: { enabled: false, blocker: null, sandbox: false },
    }
    mount()

    const user = userEvent.setup()
    await user.type(await screen.findByLabelText('شماره‌ی شبا'), 'ir82 ۰۵۴۰ 1026-8002 0817 9090 02')
    await user.type(screen.getByLabelText('نامِ صاحبِ حساب'), 'مدیر مجتمع')
    await user.click(screen.getByRole('button', { name: /ثبت برای بررسی/ }))

    await waitFor(() => expect(state.sent).toHaveLength(1))
    expect(state.sent[0]).toEqual({
      path: '/settlement-account',
      body: { iban: 'IR820540102680020817909002', holder_name: 'مدیر مجتمع' },
    })
    expect(await screen.findByText('حسابِ بانکی برای بررسی ثبت شد.')).toBeTruthy()
  })

  it('حسابِ تأییدشده: وضعیت و شبای فعلی پیش‌فرضِ فرم‌اند و درگاه «فعال» است', async () => {
    state.response = {
      account: {
        iban: 'IR820540102680020817909002',
        holderName: 'مدیر مجتمع',
        status: 'active',
        statusLabel: 'تأییدشده — پرداختِ اینترنتی فعال',
        submittedAt: '۱۴۰۵/۰۸/۰۹ ۱۰:۰۰',
        reviewedAt: '۱۴۰۵/۰۸/۰۹ ۱۲:۰۰',
        reviewNote: null,
      },
      onlineBills: { enabled: true, blocker: null, sandbox: false },
    }
    mount()

    expect(await screen.findByText('تأییدشده — پرداختِ اینترنتی فعال')).toBeTruthy()
    expect(screen.getByText(/مستقیم به شبای تأییدشده‌ی مجتمع/)).toBeTruthy()
    expect(screen.getByLabelText<HTMLInputElement>('شماره‌ی شبا').value).toBe(
      'IR820540102680020817909002',
    )
  })
})
