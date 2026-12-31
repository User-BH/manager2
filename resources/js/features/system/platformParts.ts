import { toastError, promptText } from '@/shared/lib/alert'

export interface Option {
  value: number | string
  label: string
}

export const AUDIENCES: Option[] = [
  { value: 'all', label: 'همه‌ی کاربران' },
  { value: 'managers', label: 'همه‌ی مدیران مجتمع‌ها' },
  { value: 'residents', label: 'همه‌ی اعضای واحدها' },
  { value: 'manager', label: 'مدیر یک مجتمع' },
  { value: 'complex', label: 'اعضای یک مجتمع' },
]

/** مخاطب‌هایی که باید مجتمعشان انتخاب شود */
export const needsComplex = (audience: string) => audience === 'manager' || audience === 'complex'

export const STATUS_COLOR: Record<string, string> = {
  draft: 'amber',
  published: 'emerald',
  cancelled: 'rose',
  scheduled: 'sky',
  sending: 'sky',
  finished: 'emerald',
  stopped: 'rose',
}

/** لغو با دلیلِ اجباری؛ در تاریخچه می‌ماند */
export async function askReason(title: string): Promise<string | null> {
  const reason = await promptText({
    title,
    placeholder: 'دلیل',
    confirmLabel: 'لغو کن',
    required: true,
  })
  if (reason !== null && reason.trim().length < 3) {
    toastError('دلیل را کامل‌تر بنویسید.')
    return null
  }
  return reason
}
