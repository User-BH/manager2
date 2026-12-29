import { describe, expect, it } from 'vitest'
import { cleanPhone, contactPhone } from '@/shared/lib/iranPhone'

describe('شماره موبایل یا شماره دفتر', () => {
  it('حرف و نماد وارد نمی‌شود و رقم فارسی و پیش‌شماره‌ی کشور یکدست می‌شود', () => {
    expect(cleanPhone('۰۹۱۲abc سلام۳۴۵-۶۷۸۹')).toBe('09123456789')
    expect(cleanPhone('+989123456789')).toBe('09123456789')
    expect(cleanPhone('00989123456789')).toBe('09123456789')
    expect(cleanPhone('091234567890000')).toBe('09123456789')
  })

  it.each(['09123456789', '02188776655', '۰۲۱-۸۸۷۷۶۶۵۵', '88776655'])('%s پذیرفته است', (phone) => {
    expect(contactPhone.safeParse(phone).success).toBe(true)
  })

  it.each(['', '123', '0912345678', 'سلام', '0912'])('«%s» پذیرفته نیست', (phone) => {
    expect(contactPhone.safeParse(phone).success).toBe(false)
  })
})
