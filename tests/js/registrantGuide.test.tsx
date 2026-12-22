import { fireEvent, render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it, vi } from 'vitest'
import { RegistrantGuide } from '@/features/registrant/RegistrantGuide'
import * as content from '@/features/registrant/guideContent'

/** «راهنما» ِ داشبوردِ ثبت‌نامِ اولیه (۱۵/۲؛ سندِ داشبوردِ اولیه ۳ تا ۶ و ۲۰.۱) */

function show(path = '/dashboard') {
  window.scrollTo = vi.fn()
  return render(
    <MemoryRouter initialEntries={[path]}>
      <RegistrantGuide />
    </MemoryRouter>,
  )
}

describe('راهنمای داشبوردِ اولیه', () => {
  it('صفحه‌ی اصلی: معرفی، جای ویدئو، دو کارتِ مسیر و نُه پرسش', () => {
    show()
    const guide = screen.getByRole('region', { name: 'راهنما' })

    expect(within(guide).getByText(/مدیریتِ مجتمع و ارتباطِ مدیران/)).toBeTruthy()
    expect(within(guide).getByRole('img', { name: 'ویدئوی معرفیِ ساکنا — به‌زودی' })).toBeTruthy()
    // جای ویدئو پیوند به صفحه‌ی دیگر نیست (سند ۳.۲)
    expect(guide.querySelector('a[href="/demo"]')).toBeNull()

    for (const name of ['مدیریت مجتمع', 'عضویت در مجتمع']) {
      expect(within(guide).getByRole('button', { name: new RegExp(name) })).toBeTruthy()
    }
    const faq = within(guide)
      .getAllByRole('button')
      .filter((b) => b.hasAttribute('aria-expanded'))
    expect(faq.map((b) => b.textContent)).toEqual(content.GUIDE_FAQ.map((f) => f.title))
  })

  it('Accordion با کلیک باز و بسته می‌شود و بسته‌اش در دسترسِ صفحه‌کلید نیست', () => {
    show()
    const toggle = screen.getByRole('button', { name: content.GUIDE_FAQ[0].title })
    const panel = document.getElementById(toggle.getAttribute('aria-controls') ?? '') as HTMLElement

    expect(toggle.getAttribute('aria-expanded')).toBe('false')
    expect(panel.hasAttribute('inert')).toBe(true)
    fireEvent.click(toggle)
    expect(toggle.getAttribute('aria-expanded')).toBe('true')
    expect(panel.hasAttribute('inert')).toBe(false)
    expect(panel.textContent).toContain(content.GUIDE_FAQ[0].body)
    fireEvent.click(toggle)
    expect(toggle.getAttribute('aria-expanded')).toBe('false')
  })

  it('مسیرِ مدیر: یازده مرحله‌ی شماره‌دار، ویدئوی جدا و بازگشت به صفحه‌ی اصلی', () => {
    show()
    fireEvent.click(screen.getByRole('button', { name: /مدیریت مجتمع/ }))

    expect(screen.getByRole('heading', { name: 'مسیرِ مدیریتِ مجتمع' })).toBeTruthy()
    expect(screen.getByRole('img', { name: 'ویدئوی راهنمای مدیر — به‌زودی' })).toBeTruthy()
    const steps = within(screen.getByRole('list', { name: 'مراحلِ مدیر شدن' })).getAllByRole(
      'listitem',
    )
    // ۱۶/۲: «نام و تعدادِ واحدها» پیش از پلن
    expect(steps).toHaveLength(11)
    expect(steps[0].textContent).toContain('۱')
    expect(steps[2].textContent).toContain('نام و تعدادِ واحدها')
    expect(steps[10].textContent).toContain('مدیریتِ اعضا')

    fireEvent.click(screen.getByRole('button', { name: 'بازگشت' }))
    expect(screen.getByRole('button', { name: /عضویت در مجتمع/ })).toBeTruthy()
  })

  it('مسیرِ عضویت: سه روش و QR از دعوتِ مستقیم جداست', () => {
    show('/dashboard?guide=member')

    for (const method of content.MEMBER_METHODS) {
      expect(screen.getByRole('list', { name: method.title })).toBeTruthy()
    }
    expect(screen.getByText('اسکنِ QR به‌تنهایی عضویت نیست.')).toBeTruthy()
    expect(screen.getByText('مدیر از پیش تأیید کرده؛ تأییدِ دوباره لازم نیست.')).toBeTruthy()
    expect(screen.getByText(content.AFTER_JOIN)).toBeTruthy()
  })

  it('مسیرِ ناشناخته صفحه‌ی اصلی را نشان می‌دهد', () => {
    show('/dashboard?guide=admin')
    expect(screen.getByRole('button', { name: /مدیریت مجتمع/ })).toBeTruthy()
  })

  it('با رسیدنِ ویدئو، پخش‌کننده‌ی بومی با زیرنویسِ فارسی می‌آید', () => {
    vi.spyOn(content, 'GUIDE_VIDEOS', 'get').mockReturnValue({
      demo: { src: '/videos/demo.mp4', captions: '/videos/demo.fa.vtt' },
      manager: null,
      member: null,
    })
    const { container } = show()
    const video = container.querySelector('video') as HTMLVideoElement

    expect(video.getAttribute('src')).toBe('/videos/demo.mp4')
    expect(video.hasAttribute('controls')).toBe(true)
    expect(video.querySelector('track[kind="captions"]')?.getAttribute('srclang')).toBe('fa')
    vi.restoreAllMocks()
  })
})
