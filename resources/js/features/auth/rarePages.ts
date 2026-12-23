/**
 * صفحه‌های نادرِ island ِ ورود در یک ماژول (مرحلهٔ ۱۳ · فاز ۱) تا با یک چانکِ تنبل بیایند و فهرستِ وابستگی‌هایشان
 * در باندلِ ورود دو بار نیاید.
 */
export { RecoverAccountPage } from './RecoverAccountPage'
export { default as UsernameLoginPage } from './UsernameLoginPage'
// گامِ دومِ سوپر ادمین با Authenticator (۲۰۲۶-۱۰-۲۵): همان چانکِ ورود با نام کاربری
export { default as TwoFactorLoginPage } from './TwoFactorLoginPage'
// «ورود با ایمیل» زیرِ فرمِ شماره (مرحلهٔ ۱۶ · فاز ۴)
export { EmailLoginForm } from './components/EmailLoginForm'
