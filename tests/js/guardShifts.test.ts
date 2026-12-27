import { describe, expect, it } from 'vitest'
import { dayLabel, nextShiftDays, worksOn } from '@/features/operations/guardShifts'

/** همان روزهایی که `ComplexOperationsTest` برای سرور می‌سنجد: ۱ دی ۱۴۰۵ = ۲۲ دسامبرِ ۲۰۲۶، سه‌شنبه («جزئیات ۳»، بندِ ۱۸) */
const base = {
  employed_from: '2026-12-22',
  employed_to: '2026-12-31',
  shift_weekdays: [] as number[],
  shift_start: '',
  shift_gap: '',
}
const days = (extra: object) =>
  Array.from({ length: 12 }, (_, i) => i + 1).filter((d) =>
    worksOn({ ...base, shift_pattern: '', ...extra }, `2026-12-${21 + d}`),
  )

describe('روزهای شیفت نگهبانی', () => {
  it('چهار الگو همان روزهای سرور را می‌دهند', () => {
    expect(days({ shift_pattern: 'odd' })).toEqual([1, 3, 5, 7, 9])
    expect(days({ shift_pattern: 'even' })).toEqual([2, 4, 6, 8, 10])
    expect(days({ shift_pattern: 'weekdays', shift_weekdays: [2, 5] })).toEqual([1, 4, 8])
    expect(days({ shift_pattern: 'interval', shift_start: '2026-12-23', shift_gap: '3' })).toEqual([
      2, 6, 10,
    ])
    expect(days({ shift_pattern: 'interval', shift_start: '2026-12-23', shift_gap: '0' })).toEqual(
      [],
    )
  })

  it('پیش‌نمایش از امروز یا شروع استخدام می‌شمارد و نام روز را می‌نویسد', () => {
    expect(dayLabel('2026-12-22')).toBe('سه‌شنبه ۱ دی')
    const odd = { ...base, shift_pattern: 'odd' }
    expect(nextShiftDays(odd, 2, '2026-12-01')).toEqual(['سه‌شنبه ۱ دی', 'پنجشنبه ۳ دی'])
    expect(nextShiftDays(odd, 5, '2026-12-29')).toEqual(['چهارشنبه ۹ دی'])
  })
})
