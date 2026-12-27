/* دفترِ هزینه و درآمد (۱۶/۹): شکلِ داده‌ی `LedgerController`، برای صفحه، فرم و گزارش. */
import type { PageMeta } from '@/shared/ui/Pager'

export type LedgerKind = 'expenses' | 'incomes'

export interface Slice {
  key: string
  label: string
  total: number
  count: number
}

export interface MonthTotal {
  period: string
  label: string
  total: number
}

export interface LedgerEntry {
  id: number
  title: string
  amount: number
  type: string
  typeLabel: string
  /** نامِ دلخواهی که برای «سایر» نوشته شده */
  typeNote: string | null
  description: string | null
  date: string | null
  dateIso: string | null
  periodLabel: string
  revisions: { at: string; by: string | null; text: string }[]
  removeReason: string | null
}

export interface LedgerPageData {
  currency: string
  types: { value: string; label: string }[]
  summary: {
    count: number
    total: number
    previous: number | null
    types: Slice[]
    months: MonthTotal[]
  } | null
  items: LedgerEntry[]
  meta: PageMeta
}

/** صفحه‌ی ثبت و ویرایش؛ `days` همه‌ی روزهای هم‌ثبتِ همین ردیف است */
export interface LedgerFormData {
  types: { value: string; label: string }[]
  item?: LedgerEntry
  days?: { date: string; amount: number }[]
}

export const OTHER_TYPE = 'other'
/** همان `SaveLedgerEntryRequest::MAX_DAYS` */
export const MAX_DAYS = 93
/** سقفِ «چند روزِ دلخواه» */
export const MAX_PICKED = 15

const DAY_MS = 86_400_000

/** روزهای میانِ دو تاریخ با خودِ دو سر؛ بازه‌ی وارونه یا ناقص خالی است */
export function daysBetween(from: string, to: string): string[] {
  const start = Date.parse(`${from}T00:00:00Z`)
  const end = Date.parse(`${to}T00:00:00Z`)
  if (!(end >= start)) return []
  // بیش از سقف ساخته نمی‌شود؛ یکی بیشتر تا فرم خطایش را بگوید
  const count = Math.min((end - start) / DAY_MS, MAX_DAYS) + 1
  return Array.from({ length: count }, (_, i) =>
    new Date(start + i * DAY_MS).toISOString().slice(0, 10),
  )
}

/** سهمِ هر روز — همان حسابِ `SaveLedgerEntryRequest::entry`: باقی‌مانده یک ریال یک ریال روی روزهای اول */
export function dayShares(days: string[], amount: number, spread: 'same' | 'equal'): number[] {
  if (spread === 'same') return days.map(() => amount)
  const base = Math.floor(amount / days.length)
  const extra = amount % days.length
  return days.map((_, index) => base + (index < extra ? 1 : 0))
}

export interface LedgerReport {
  title: string
  rangeLabel: string
  currency: string
  count: number
  total: number
  average: number
  types: Slice[]
  months: MonthTotal[]
  rows: LedgerEntry[]
  truncated: boolean
}

/** واژه‌های هر دفتر، یک جا */
export const LEDGER_TEXT = {
  expenses: { title: 'هزینه‌ها', one: 'هزینه', any: 'هزینه‌ای', report: 'گزارش هزینه‌ها' },
  incomes: { title: 'درآمدها', one: 'درآمد', any: 'درآمدی', report: 'گزارش درآمدها' },
} as const
