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
  username: string | null
  /** «ورود با رمز عبور» ثبت شده */
  passwordLogin: boolean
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
