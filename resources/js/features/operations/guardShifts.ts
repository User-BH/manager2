import {
  faDigits,
  fromIso,
  isoTodayInTehran,
  JALALI_MONTHS,
  JALALI_WEEKDAYS,
  jalaliWeekday,
} from '@/shared/lib/jalali'

export type Pattern = 'odd' | 'even' | 'weekdays' | 'interval'

export const PATTERNS: { value: Pattern; label: string }[] = [
  { value: 'odd', label: 'روزهای فرد ماه' },
  { value: 'even', label: 'روزهای زوج ماه' },
  { value: 'weekdays', label: 'روزهای انتخابی هفته' },
  { value: 'interval', label: 'از تاریخ انتخابی چند روز در میان' },
]

interface Schedule {
  employed_from: string
  employed_to: string
  shift_pattern: string
  shift_weekdays: number[]
  shift_start: string
  shift_gap: string
}

const DAY = 86_400_000
const plus = (iso: string, days: number) =>
  new Date(Date.parse(`${iso}T00:00:00Z`) + days * DAY).toISOString().slice(0, 10)

/** همان قاعده‌ی `GuardRoster::worksOn` ِ سرور، برای پیش‌نمایشِ فرم */
export function worksOn(schedule: Schedule, iso: string): boolean {
  const { employed_from, employed_to, shift_pattern } = schedule
  if (iso < employed_from || (employed_to !== '' && iso > employed_to)) return false
  switch (shift_pattern) {
    case 'odd':
      return fromIso(iso).jd % 2 === 1
    case 'even':
      return fromIso(iso).jd % 2 === 0
    case 'weekdays':
      return schedule.shift_weekdays.includes(new Date(`${iso}T00:00:00Z`).getUTCDay())
    case 'interval': {
      const gap = Number(schedule.shift_gap)
      if (!schedule.shift_start || !Number.isInteger(gap) || gap < 1 || iso < schedule.shift_start)
        return false
      const passed = (Date.parse(iso) - Date.parse(schedule.shift_start)) / DAY
      return passed % (gap + 1) === 0
    }
    default:
      return false
  }
}

/** «شنبه ۵ دی» */
export function dayLabel(iso: string): string {
  const { jy, jm, jd } = fromIso(iso)
  return `${JALALI_WEEKDAYS[jalaliWeekday(jy, jm, jd)]} ${faDigits(jd)} ${JALALI_MONTHS[jm - 1]}`
}

export function nextShiftDays(
  schedule: Schedule,
  count: number,
  today = isoTodayInTehran(),
): string[] {
  const days: string[] = []
  let iso = schedule.employed_from > today ? schedule.employed_from : today
  for (let step = 0; step < 130 && days.length < count; step++, iso = plus(iso, 1))
    if (worksOn(schedule, iso)) days.push(dayLabel(iso))
  return days
}
