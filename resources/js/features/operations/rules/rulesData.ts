import type { PageMeta } from '@/shared/ui/Pager'
import { api } from '@/shared/lib/api'
import type { OwnedFile, Week } from '../communityParts'

export interface RuleEntry {
  id: number
  kind: 'rule' | 'post'
  title: string
  body: string | null
  publishedAt: string
  files: OwnedFile[]
}

/** همان سقف‌های `RuleEntry` ِ سرور */
export const RULE_LIMITS = { title: 80, body: 1500, files: 5 } as const

export interface WorkingHours {
  days: { day: number; label: string; from: string | null; to: string | null }[]
  week: Week
  note: string | null
  updatedAt: string
}

export interface RulesPageData {
  hours: WorkingHours | null
  rules: RuleEntry[]
  items: RuleEntry[]
  meta: PageMeta
}

/** تابلوی آیین‌نامه؛ یک پاسخ برای مدیر و واحد */
export const fetchRules = (page: number, signal: AbortSignal) =>
  api<Omit<RulesPageData, 'items'> & { data: RuleEntry[] }>(`/rules?page=${page}`, { signal }).then(
    ({ data, ...rest }): RulesPageData => ({ ...rest, items: data }),
  )
