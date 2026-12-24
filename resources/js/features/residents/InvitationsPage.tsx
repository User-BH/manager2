import { Inbox, Link2, QrCode as QrIcon, Send, Smartphone } from 'lucide-react'
import { PageHeader, SectionCards } from '@/shared/ui/Card'
import { useDocumentTitle } from '@/shared/hooks'

/** «دعوت» (مرحلهٔ ۱۶ · فاز ۶): سه کارتِ سندِ مدیر — QR، لینک و دعوتِ درون‌برنامه‌ای */
export function InvitationsPage() {
  useDocumentTitle('دعوت')

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="دعوت" text="سه راه برای آوردن مالک‌ها و مستأجرها به مجتمع." />
      <SectionCards
        cards={[
          {
            to: '/invitations/qr',
            icon: QrIcon,
            title: 'ساخت QR کد دعوت',
            text: 'برای تابلوی مجتمع. هر کسی که اسکن کند درخواست می‌فرستد و شما تأیید می‌کنید.',
          },
          {
            to: '/invitations/link',
            icon: Link2,
            title: 'ساخت لینک دعوت',
            text: 'برای گروه خود واحدها. هر کسی که بازش کند بدون تأیید شما عضو می‌شود.',
          },
          {
            to: '/invitations/in-app',
            icon: Smartphone,
            title: 'دعوت درون برنامه‌ای',
            text: 'ارسال دعوت به شماره‌ها یا فایل اکسل، و دیدن درخواست‌های رسیده.',
          },
        ]}
      />
    </div>
  )
}

export function InAppInvitationsPage() {
  useDocumentTitle('دعوت درون برنامه‌ای')

  return (
    <div className="flex flex-col gap-5">
      <PageHeader title="دعوت درون برنامه‌ای" back="/invitations" />
      <SectionCards
        cards={[
          {
            to: '/invitations/send',
            icon: Send,
            title: 'ارسال دعوت',
            text: 'شماره‌ی موبایل‌ها را بنویسید یا فایل اکسل بدهید.',
          },
          {
            to: '/invitations/received',
            icon: Inbox,
            title: 'دعوت‌های دریافتی',
            text: 'کسانی که درخواست عضویت داده‌اند؛ تأیید یا رد با شماست.',
          },
        ]}
      />
    </div>
  )
}
