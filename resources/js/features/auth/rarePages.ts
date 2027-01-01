/**
 * صفحه‌های نادرِ island ِ ورود در یک ماژول (مرحلهٔ ۱۳ · فاز ۱) تا با یک چانکِ تنبل بیایند و فهرستِ وابستگی‌هایشان
 * در باندلِ ورود دو بار نیاید.
 */
export { default as UsernameLoginPage } from './UsernameLoginPage'
// گامِ دومِ سوپر ادمین با Authenticator (۲۰۲۶-۱۰-۲۵): همان چانکِ ورود با نام کاربری
export { default as TwoFactorLoginPage } from './TwoFactorLoginPage'
// «ورود با رمز عبور» زیرِ فرمِ شماره («جزئیات ۸»، بندِ ۶)
export { PasswordLoginForm } from './components/PasswordLoginForm'
