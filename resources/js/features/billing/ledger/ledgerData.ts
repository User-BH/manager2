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
    collected: number | null
    types: Slice[]
    months: MonthTotal[]
  } | null
  items: LedgerEntry[]
  meta: PageMeta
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
