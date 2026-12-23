export interface ProfileFields {
  id: number
  name: string
  /** تصویرِ canonical ِ حساب (مرحلهٔ ۱۰ · فاز ۷) */
  avatarUrl?: string | null
  firstName: string | null
  lastName: string | null
  needsName: boolean
  phone: string | null
  /** فیلدهای لازمِ مانده؛ خالی یعنی قفلِ «اطلاعاتِ شخصی» باز است (۱۶/۴) */
  personalMissing: string[]
  email: string | null
  /** «ورود با ایمیل» ثبت و تأیید شده */
  emailLogin: boolean
  nationalId: string | null
  birthDate: string | null
  role: string
  roleLabel: string
  isAdmin: boolean
  isActive: boolean
  canMessage: boolean
  joinedAt: string
  complex: { id: number; name: string } | null
}

export interface ProfileResponse {
  profile: ProfileFields
}

/** نشست‌ها و دستگاه‌های مورداعتماد (مرحلهٔ ۵ · فاز ۱۰) — شکلِ `/profile/sessions`. */
export interface SecurityOverview {
  /** درایورِ نشست database است و فهرست واقعی است. */
  supported: boolean
  sessions: {
    /** HMACِ شناسه‌ی نشست؛ خودِ شناسه راز است و هرگز به مرورگر نمی‌آید. */
    id: string
    device: string
    ip: string | null
    lastActiveAt: string
    current: boolean
  }[]
  devices: {
    id: number
    device: string
    lastUsedAt: string | null
    expiresAt: string
    current: boolean
  }[]
  absoluteLifetimeMinutes: number
}

export interface LoginEventRow {
  id: number
  event: string
  failed: boolean
  device: string
  ip: string | null
  at: string
}
