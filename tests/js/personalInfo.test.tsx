import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { PersonalInfoForm } from '@/features/profile/PersonalInfoForm'
import { ProfilePage } from '@/features/profile/ProfilePage'
import { useAuthStore } from '@/shared/stores/authStore'
import type { CurrentUser } from '@/shared/types'
import type { ProfileFields } from '@/features/profile/types'

/**
 * «اطلاعات کاربری» ِ همه‌ی داشبوردها (سندِ «اطلاعات کاربری»؛ مرحلهٔ ۱۶ · فاز ۴): فقط سه بخش، و فرمِ «اطلاعات شخصی» با پنج
 * فیلدِ لازم. نام و نام خانوادگیِ جدا از مرحلهٔ ۹ · فاز ۳ می‌آید؛ نامِ نمایشی را سرور می‌سازد (`PersonNameTest`).
 */

const apiMock = vi.hoisted(() => vi.fn())
const confirm = vi.hoisted(() => vi.fn(() => Promise.resolve(true)))
vi.mock('@/shared/lib/api', () => ({
  api: apiMock,
  setCsrfToken: vi.fn(),
  ApiError: class extends Error {
    errors: Record<string, string[]> = {}
  },
}))
vi.mock('@/shared/lib/alert', () => ({
  alertError: vi.fn(),
  toastSuccess: vi.fn(),
  confirmAction: confirm,
}))

function profile(overrides: Partial<ProfileFields> = {}): ProfileFields {
  return {
    id: 1,
    name: 'سارا امینی',
    firstName: 'سارا',
    lastName: 'امینی',
    needsName: false,
    phone: '09120000002',
    personalMissing: [],
    username: null,
    passwordLogin: false,
    nationalId: '0012345679',
    birthDate: '1990-05-04',
    role: 'owner',
    roleLabel: 'مالک',
    isAdmin: false,
    isActive: true,
    canMessage: true,
    joinedAt: '۱۴۰۵/۰۷/۱۵',
    complex: null,
    ...overrides,
  }
}

const incomplete = () =>
  profile({
    name: 'وحید حسنعلی پور مرادی',
    firstName: null,
    lastName: null,
    needsName: true,
    nationalId: null,
    birthDate: null,
    personalMissing: ['نام', 'نام خانوادگی', 'تاریخ تولد', 'کد ملی'],
  })

const save = () => screen.getByRole('button', { name: /ذخیره اطلاعات شخصی/ })
const puts = () => apiMock.mock.calls.filter(([, options]) => options?.method === 'PUT')

beforeEach(() => {
  apiMock.mockReset().mockResolvedValue({})
  confirm.mockReset().mockResolvedValue(true)
})

describe('فرم «اطلاعات شخصی»', () => {
  it('نام یک‌تکه‌ی قدیمی در دو ورودی پر می‌آید و فقط کد ملی و تاریخ تولد خالی‌اند', () => {
    render(<PersonalInfoForm profile={incomplete()} onSaved={vi.fn()} />)

    expect(screen.getByRole('status')).toHaveTextContent('تاریخ تولد، کد ملی')
    expect(screen.getByLabelText('نام')).toHaveValue('وحید')
    expect(screen.getByLabelText('نام خانوادگی')).toHaveValue('حسنعلی پور مرادی')
    expect(screen.getByLabelText('شماره موبایل')).toHaveValue('09120000002')
    expect(screen.getByLabelText('شماره موبایل')).toBeDisabled()
    expect(screen.getByLabelText('کد ملی')).toHaveValue('')
  })

  it('نویسه‌ی نامجاز اصلاً تایپ نمی‌شود و دلیلش زیر ورودی می‌آید', async () => {
    const user = userEvent.setup()
    render(<PersonalInfoForm profile={incomplete()} onSaved={vi.fn()} />)

    await user.clear(screen.getByLabelText('نام'))
    await user.type(screen.getByLabelText('نام'), 'Sara2سارا!')
    expect(screen.getByLabelText('نام')).toHaveValue('سارا')
    expect(screen.getByText(/حروف فارسی/)).toBeInTheDocument()
    await user.type(screen.getByLabelText('کد ملی'), 'ab00۱۲۳۴۵۶۷۹۹۹')
    expect(screen.getByLabelText('کد ملی')).toHaveValue('0012345679')
  })

  it('دو بخش نام، کد ملی و تاریخ را می‌فرستد — نه `name`، نه ایمیل و نه شماره', async () => {
    const user = userEvent.setup()
    const onSaved = vi.fn()
    render(<PersonalInfoForm profile={incomplete()} onSaved={onSaved} />)

    await user.clear(screen.getByLabelText('نام خانوادگی'))
    await user.type(screen.getByLabelText('نام خانوادگی'), 'حسنعلی‌پور مرادی')
    await user.type(screen.getByLabelText('کد ملی'), '۰۰۱۲۳۴۵۶۷۹')
    await user.click(save())

    await waitFor(() => expect(onSaved).toHaveBeenCalled())
    expect(apiMock.mock.calls[0][0]).toBe('/profile')
    expect(apiMock.mock.calls[0][1].body).toEqual({
      first_name: 'وحید',
      last_name: 'حسنعلی‌پور مرادی',
      national_id: '0012345679',
      birth_date: null,
    })
    // از ابتدا ناقص بود: هشدارِ «قفل برمی‌گردد» معنا ندارد
    expect(confirm).not.toHaveBeenCalled()
  })

  it.each([
    ['نام', 'س', 'نام حداقل ۲ حرف است.'],
    ['کد ملی', '1234567890', 'کد ملی معتبر نیست.'],
    ['کد ملی', '123', 'کد ملی معتبر نیست.'],
  ])('%s با «%s» قبل از ارسال گرفته می‌شود', async (label, value, message) => {
    const user = userEvent.setup()
    render(<PersonalInfoForm profile={profile()} onSaved={vi.fn()} />)

    expect(screen.queryByRole('status')).toBeNull()
    await user.clear(screen.getByLabelText(label))
    await user.type(screen.getByLabelText(label), value)
    await user.click(save())

    expect(await screen.findByText(message)).toBeInTheDocument()
    expect(apiMock).not.toHaveBeenCalled()
  })

  it('خالی‌کردن فیلد لازم قبل از ذخیره می‌گوید داشبورد بسته می‌شود؛ انصراف چیزی نمی‌فرستد', async () => {
    const user = userEvent.setup()
    confirm.mockResolvedValueOnce(false)
    render(<PersonalInfoForm profile={profile()} onSaved={vi.fn()} />)

    await user.clear(screen.getByLabelText('کد ملی'))
    await user.click(save())
    await waitFor(() => expect(confirm).toHaveBeenCalledOnce())
    expect(puts()).toHaveLength(0)

    await user.click(save())
    await waitFor(() => expect(puts()).toHaveLength(1))
    expect(puts()[0][1].body).toMatchObject({ national_id: null, birth_date: '1990-05-04' })
  })
})

describe('صفحه‌ی «اطلاعات کاربری»', () => {
  function renderPage(user: Partial<CurrentUser> = {}) {
    apiMock.mockImplementation((path: string) =>
      Promise.resolve(path === '/profile' ? { profile: profile() } : {}),
    )
    useAuthStore.setState({
      user: { id: 1, pendingInvitations: 1, accountState: 'member', ...user } as CurrentUser,
      isLoading: false,
    })
    render(
      <QueryClientProvider
        client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
      >
        <MemoryRouter>
          <ProfilePage />
        </MemoryRouter>
      </QueryClientProvider>,
    )
  }

  /** سند: «فقط همین‌ها و هیچ آیتمِ دیگری» — فهرستِ صریحِ سند، نه خودِ پیکربندی */
  it('دقیقاً سه بخش دارد: تصویر با تاریخ عضویت، اطلاعات شخصی، نام کاربری و رمز عبور', async () => {
    renderPage()

    const photo = await screen.findByRole('region', { name: 'تصویر پروفایل' })
    expect(photo).toHaveTextContent('عضو ساکنا از ۱۴۰۵/۰۷/۱۵')
    expect(screen.getAllByRole('heading', { level: 2 }).map((h) => h.textContent)).toEqual([
      'اطلاعات شخصی',
      'نام کاربری و رمز عبور',
    ])
    expect(apiMock.mock.calls.map(([path]) => path)).toEqual(['/profile'])
  })

  it('مدیر سامانه نام کاربری‌اش را این‌جا عوض نمی‌کند', async () => {
    renderPage({ usesPassword: true, isSuperAdmin: true })

    expect(await screen.findByText('تغییر رمز عبور', { selector: 'h2' })).toBeInTheDocument()
    expect(screen.queryByText('نام کاربری و رمز عبور')).toBeNull()
  })
})
