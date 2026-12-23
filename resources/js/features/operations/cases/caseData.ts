import type { EntitlementKey } from '@/shared/layout/DashboardGuards'
import type { PageMeta } from '@/shared/ui/Pager'
import type { Option } from '../operationsParts'

/** خسارت و شکایت یک سازوکارند؛ `box` هم نامِ مسیر است، هم مجوز و هم کلیدِ پلن */
export type CaseBox = 'incidents' | 'complaints'

export const CASE_TEXT: Record<
  CaseBox,
  { feature: EntitlementKey; noun: string; list: string; manage: string; create: string }
> = {
  incidents: {
    feature: 'incidents',
    noun: 'حادثه',
    list: 'ثبت خسارات و حوادث',
    manage: 'ایجاد خسارات و حوادث',
    create: 'ثبتِ خسارت یا حادثه',
  },
  complaints: {
    feature: 'complaints',
    noun: 'شکایت',
    list: 'ثبت شکایات',
    manage: 'ایجاد شکایات',
    create: 'ثبتِ شکایت',
  },
}

export interface CaseRow {
  id: number
  number: string
  title: string
  categoryLabel: string
  severityLabel: string
  status: string
  statusLabel: string
  statusColor: string
  occurredOn: string
  createdAt: string | null
  unitLabel: string
  fromManager: boolean
  visibilityLabel: string
  reporter?: string | null
}

export interface CaseOptions {
  categories: Option[]
  severities: Option[]
  statuses: Option[]
  units: Option[]
}

export interface CasesPageData {
  items: CaseRow[]
  meta: PageMeta
  can: { manage: boolean }
  options: CaseOptions
}

export interface CaseMessage {
  id: number
  memberId: number | null
  member: string
  byManager: boolean
  author: string
  mine: boolean
  body: string | null
  tags: string[]
  at: string
}

export interface CaseDetail {
  incident: CaseRow & {
    description: string
    location: string | null
    canAttach: boolean
    canWrite: boolean
    attachments: { id: number; name: string; hidden: boolean; url: string }[]
    // فقط مدیر
    assigneeId?: number | null
    adminNote?: string | null
    visibility?: string
    visibleUnitIds?: number[]
    visiblePeopleIds?: number[]
    expenseId?: number | null
    canLinkExpense?: boolean
  }
  messages: CaseMessage[]
  history: { at: string | null; summary: string; note: string | null; actor: string | null }[]
  managers: Option[]
  quickReplies: string[]
}
