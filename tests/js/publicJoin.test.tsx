import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

/**
 * QR ِ ورودِ عمومی و ثبت‌نام از پیوندِ دعوت در رابط (مرحلهٔ ۱۰ · فاز ۵؛ بندهای ۲۲، ۲۳، ۲۵ و ۹۰).
 *
 * قاعده‌ی قطعی در سرور است (`PublicJoinTest`، `DirectInvitationRoutingTest`)؛ اینجا سنجیده می‌شود که رابط
 * چه می‌فرستد و چه نشان می‌دهد: اسکن عضویت نیست و درخواست فقط با کلیکِ خودِ کاربر می‌رود، کد از نشانی پاک
 * می‌شود، توکنِ دعوت فقط وقتی هست همراهِ ثبت‌نام می‌رود، و مدیر دو مسیر را جدا می‌بیند.
 */

const calls = vi.hoisted(() => ({
  list: [] as { path: string; options?: { method?: string; body?: unknown } }[],
}))
const routes = vi.hoisted((): { map: Record<string, unknown> } => ({ map: {} }))
const toastTopSuccess = vi.hoisted(() => vi.fn())

vi.mock('@/shared/lib/api', () => {
  class ApiError extends Error {
    status = 422
    errors: Record<string, string[]> = {}
    fieldError(field: string) {
      return this.errors[field]?.[0]
    }
  }
  return {
    ApiError,
    setCsrfToken: vi.fn(),
    api: vi.fn((path: string, options?: { method?: string; body?: unknown }) => {
      calls.list.push({ path, options })
      const key = `${options?.method ?? 'GET'} ${path}`
      const value = key in routes.map ? routes.map[key] : routes.map[path]
      if (value instanceof Error) return Promise.reject(value)
      return Promise.resolve(value ?? {})
    }),
  }
})
vi.mock('@/shared/lib/alert', () => ({
  toastTopSuccess,
  toastTopError: vi.fn(),
  toastSuccess: vi.fn(),
  toastError: vi.fn(),
  alertError: vi.fn(),
  confirmAction: vi.fn(() => Promise.resolve(true)),
}))

const { JoinPage } = await import('@/features/auth/JoinPage')
const { afterSignIn, joinCode, joiningComplex, takeJoinCodeFromUrl } =
  await import('@/features/auth/joinCode')
const { InviteQrPage, InviteLinkPage } = await import('@/features/residents/InviteCodePage')
const { pdfFromJpeg } = await import('@/features/residents/poster')
const { RegisterForm } = await import('@/features/auth/components/RegisterForm')
const { ApiError } = await import('@/shared/lib/api')

const CODE = 'Ab9_-xYzAb9_-xYzAb9_-x'

function wrap(node: React.ReactNode, path = '/') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[path]}>{node}</MemoryRouter>
    </QueryClientProvider>,
  )
}

beforeEach(() => {
  calls.list = []
  routes.map = {}
  toastTopSuccess.mockReset()
  sessionStorage.clear()
  window.history.replaceState(null, '', '/')
})

describe('کدِ QR در نشانی', () => {
  it('از # برداشته، از نشانی پاک و تا پس از ورود نگه داشته می‌شود', () => {
    window.history.replaceState(null, '', `/join#${CODE}`)

    takeJoinCodeFromUrl()

    expect(window.location.href).not.toContain(CODE)
    expect(joinCode()).toBe(CODE)
    // ورود ناوبریِ کامل است؛ پس از آن به صفحه‌ی پیوستن برمی‌گردد
    expect(afterSignIn()).toBe('/join')
  })

  it('کدِ بدشکل نگه داشته نمی‌شود و ورود به داشبورد می‌رود', () => {
    window.history.replaceState(null, '', '/join#not-a-code')
    takeJoinCodeFromUrl()

    expect(joinCode()).toBe('')
    expect(afterSignIn()).toBe('/dashboard')
  })

  it('نقطه‌ی ورود کد را پیش از پایش و تحلیل برمی‌دارد', () => {
    const entry = readFileSync(
      resolve(__dirname, '../../resources/js/app/entries/auth.tsx'),
      'utf8',
    )
    const take = entry.indexOf('takeJoinCodeFromUrl()')
    expect(take).toBeGreaterThan(-1)
    expect(take).toBeLessThan(entry.indexOf('initObservability()'))
  })

  it('هر چهار مسیرِ پایانِ ورود از همان تصمیم می‌گذرند', () => {
    for (const file of [
      'components/LoginForm.tsx',
      'VerifyOtpPage.tsx',
      'AuthPage.tsx',
      // ثبت‌نام همان ورود است (۲۰۲۶-۱۰-۳۰)؛ «فراموشیِ رمز» دیگر نیست
      'components/RegisterForm.tsx',
    ]) {
      const code = readFileSync(
        resolve(__dirname, `../../resources/js/features/auth/${file}`),
        'utf8',
      )
      expect(code, file).toContain('afterSignIn()')
      expect(code, file).not.toContain("window.location.replace('/dashboard')")
    }
  })
})

function joinRoutes(node: React.ReactNode) {
  return wrap(
    <Routes>
      <Route path="/join" element={node} />
      <Route path="/auth" element={<p>فرمِ ثبت‌نام</p>} />
    </Routes>,
    '/join',
  )
}

describe('صفحه‌ی پیوستن', () => {
  it('مهمان مستقیم به ثبت‌نام می‌رود، بی هیچ درخواستی، و نامِ مجتمع یادش می‌ماند', async () => {
    sessionStorage.setItem('sakena.joinCode', CODE)
    routes.map = {
      'POST /join-link/preview': { complexName: 'مجتمع QR', mode: 'request' },
      '/me': { user: null },
    }

    joinRoutes(<JoinPage />)

    expect(await screen.findByText('فرمِ ثبت‌نام')).toBeTruthy()
    expect(joiningComplex()).toBe('مجتمع QR')
    expect(afterSignIn()).toBe('/join')
    // کد در بدنه، نه در مسیر
    const preview = calls.list.find((c) => c.path === '/join-link/preview')
    expect(preview?.options).toMatchObject({ method: 'POST', body: { code: CODE } })
    expect(calls.list.some((c) => c.path === '/join-requests')).toBe(false)
  })

  it('پس از ثبت‌نام یا ورود، درخواستِ QR بلافاصله و یک بار می‌رود', async () => {
    sessionStorage.setItem('sakena.joinCode', CODE)
    sessionStorage.setItem('sakena.joinName', 'مجتمع QR')
    routes.map = {
      'POST /join-link/preview': { complexName: 'مجتمع QR', mode: 'request' },
      '/me': { user: { id: 7 } },
      'POST /join-requests': { message: 'درخواست شما برای مدیر «مجتمع QR» ارسال شد.' },
    }

    joinRoutes(<JoinPage />)

    expect(await screen.findByText('درخواست فرستاده شد')).toBeTruthy()
    expect(calls.list.filter((c) => c.path === '/join-requests')).toHaveLength(1)
    expect(sessionStorage.getItem('sakena.joinCode')).toBeNull()
    expect(joiningComplex()).toBe('')
  })

  it('کسی که از قبل وارد است با باز کردنِ پیوند چیزی نمی‌فرستد؛ فقط با کلیکِ خودش', async () => {
    const user = userEvent.setup()
    sessionStorage.setItem('sakena.joinCode', CODE)
    routes.map = {
      'POST /join-link/preview': { complexName: 'مجتمع QR', mode: 'request' },
      '/me': { user: { id: 7 } },
      'POST /join-requests': { message: 'رفت.' },
    }

    joinRoutes(<JoinPage />)
    const send = await screen.findByRole('button', { name: 'ارسال درخواست عضویت' })
    expect(calls.list.some((c) => c.path === '/join-requests')).toBe(false)

    await user.click(send)
    expect(await screen.findByText('درخواست فرستاده شد')).toBeTruthy()
  })

  it('لینکِ مستقیم به `enter` می‌رود، نه درخواست، و خطای سرور دیده می‌شود', async () => {
    const user = userEvent.setup()
    sessionStorage.setItem('sakena.joinCode', CODE)
    routes.map = {
      'POST /join-link/preview': { complexName: 'مجتمع لینک', mode: 'direct' },
      '/me': { user: { id: 7 } },
      'POST /join-link/enter': new ApiError('شما از قبل عضوِ همین مجتمع هستید.', 422),
    }

    joinRoutes(<JoinPage />)
    await user.click(await screen.findByRole('button', { name: 'ورود به مجتمع' }))

    expect((await screen.findByRole('alert')).textContent).toContain('از قبل عضوِ همین مجتمع')
    expect(calls.list.find((c) => c.path === '/join-link/enter')?.options).toMatchObject({
      method: 'POST',
      body: { code: CODE },
    })
    expect(calls.list.some((c) => c.path === '/join-requests')).toBe(false)
  })

  it('کدِ تازه قصدِ کدِ قبلی را به ارث نمی‌برد', () => {
    sessionStorage.setItem('sakena.joinName', 'مجتمعِ قبلی')
    window.history.replaceState(null, '', `/join#${CODE}`)
    takeJoinCodeFromUrl()

    expect(joiningComplex()).toBe('')
  })

  it('کدِ باطل یا عوض‌شده پیامِ روشن می‌دهد و فراموش می‌شود', async () => {
    sessionStorage.setItem('sakena.joinCode', CODE)
    routes.map = { 'POST /join-link/preview': new Error('404'), '/me': { user: null } }

    joinRoutes(<JoinPage />)

    expect(await screen.findByText('این دعوت معتبر نیست')).toBeTruthy()
    expect(sessionStorage.getItem('sakena.joinCode')).toBeNull()
  })
})

describe('QR و لینک در رابطِ مدیر', () => {
  const link = `https://sakena.ir/join#${CODE}`

  it('لینکِ مستقیم هشدارِ «در مجتمع نچسبانید» دارد و QR ندارد', async () => {
    routes.map = { '/invite-link': { link, createdAt: null, complexName: 'برج' } }

    wrap(<InviteLinkPage />)

    expect(screen.getByRole('note').textContent).toContain('در مجتمع نچسبانید')
    expect((await screen.findByLabelText<HTMLInputElement>('لینک دعوت')).value).toBe(link)
    expect(screen.queryByRole('img', { name: /QR/ })).toBeNull()
  })

  it('خاموش: «ساخت QR کد» همان POST است', async () => {
    const user = userEvent.setup()
    routes.map = { '/join-link': { link: null, createdAt: null, complexName: 'برج' } }

    wrap(<InviteQrPage />)
    await user.click(await screen.findByRole('button', { name: 'ساخت QR کد' }))

    await waitFor(() =>
      expect(calls.list.some((c) => c.path === '/join-link' && c.options?.method === 'POST')).toBe(
        true,
      ),
    )
  })

  it('روشن: پوستر با نامِ مجتمع، سه خروجی، و «QR کد جدید» به rotate می‌رود', async () => {
    const user = userEvent.setup()
    routes.map = { '/join-link': { link, createdAt: null, complexName: 'برج' } }

    wrap(<InviteQrPage />)

    const svg = await screen.findByRole('img', { name: 'QR دعوت به برج' })
    // ۴۵ بایت ← نسخه‌ی ۴ (۳۳ ماژول) با حاشیه‌ی آرامِ ۴ از هر سو
    expect(svg.getAttribute('viewBox')).toBe('0 0 41 41')
    expect(screen.getByRole('heading', { name: 'برج' })).toBeTruthy()
    for (const name of ['دانلود PDF', 'دانلود تصویر', 'چاپ'])
      expect(screen.getByRole('button', { name })).toBeTruthy()

    await user.click(screen.getByRole('button', { name: 'QR کد جدید' }))
    await waitFor(() =>
      expect(
        calls.list.some((c) => c.path === '/join-link/rotate' && c.options?.method === 'POST'),
      ).toBe(true),
    )
  })

  it('PDF سالم است: نشانیِ هر شیء در جدول همان جای واقعی‌اش است', async () => {
    // Blob ِ jsdom هنوز `arrayBuffer` ندارد
    const text = await new Promise<string>((resolve) => {
      const reader = new FileReader()
      reader.onload = () => resolve(reader.result as string)
      reader.readAsText(pdfFromJpeg(new Uint8Array([0xff, 0xd8, 0xff, 0xd9]), 10, 14), 'latin1')
    })
    expect(text.startsWith('%PDF-1.4')).toBe(true)
    const offsets = [...text.matchAll(/^(\d{10}) 00000 n/gm)].map((m) => Number(m[1]))
    expect(offsets).toHaveLength(5)
    offsets.forEach((offset, index) =>
      expect(text.slice(offset).startsWith(`${index + 1} 0 obj`)).toBe(true),
    )
    const start = Number(/startxref\n(\d+)/.exec(text)?.[1])
    expect(text.slice(start).startsWith('xref')).toBe(true)
  })
})

describe('ثبت‌نام از پیوندِ دعوت (بندِ ۹۰)', () => {
  async function registerThroughForm(user: ReturnType<typeof userEvent.setup>) {
    render(
      <MemoryRouter>
        <RegisterForm />
      </MemoryRouter>,
    )
    routes.map = {
      'POST /register': { otpRequired: true, phone: '09123456789', dev_code: '123456' },
    }
    await user.type(screen.getByPlaceholderText('مثلاً علی'), 'علی')
    await user.type(screen.getByPlaceholderText('مثلاً محمدی'), 'محمدی')
    await user.type(screen.getByPlaceholderText('۰۹xxxxxxxxx'), '09123456789')
    await user.click(screen.getByRole('checkbox'))
    await user.click(screen.getByRole('button', { name: /دریافت کد تایید/ }))
    await screen.findByText(/کد شش‌رقمی به شماره/)
  }

  it('بی پیوندِ دعوت فقط کد می‌رود — ثبت‌نامِ عادی', async () => {
    const user = userEvent.setup()

    await registerThroughForm(user)
    routes.map['POST /register/verify'] = { message: 'ok', joined: null }
    const boxes = screen.getAllByRole('textbox')
    for (let i = 0; i < 6; i++) await user.type(boxes[i], String(i + 1))

    await waitFor(() => expect(toastTopSuccess).toHaveBeenCalled())
    expect(calls.list.find((c) => c.path === '/register/verify')?.options?.body).toEqual({
      code: '123456',
    })
    expect(toastTopSuccess.mock.calls[0][0]).not.toContain('عضوِ')
  })

  it('توکنِ پیوند همراهِ کد می‌رود و پیامِ «عضو شدید» می‌آید', async () => {
    const user = userEvent.setup()
    const { takeInviteTokenFromUrl } = await import('@/features/auth/inviteToken')
    window.history.replaceState(null, '', '/invite#invite-token-789')
    takeInviteTokenFromUrl()

    await registerThroughForm(user)
    routes.map['POST /register/verify'] = { message: 'ok', joined: 'مجتمع مستقیم' }
    const boxes = screen.getAllByRole('textbox')
    for (let i = 0; i < 6; i++) await user.type(boxes[i], String(i + 1))

    await waitFor(() => expect(toastTopSuccess).toHaveBeenCalled())
    expect(calls.list.find((c) => c.path === '/register/verify')?.options).toMatchObject({
      body: { code: '123456', invitation_token: 'invite-token-789' },
    })
    expect(toastTopSuccess.mock.calls[0][0]).toContain('عضوِ «مجتمع مستقیم» شدید')
  })
})
