import { api } from '@/shared/lib/api'
import type { EntitlementKey } from '@/shared/layout/DashboardGuards'
import type { PageMeta } from '@/shared/ui/Pager'
import type { Option } from '../operationsParts'

/** خسارت و شکایت یک سازوکارند؛ `box` هم نامِ مسیر است، هم مجوز و هم کلیدِ پلن */
export type CaseBox = 'incidents' | 'complaints'

export const CASE_TEXT: Record<
  CaseBox,
  {
    feature: EntitlementKey
    noun: string
    /** کارتِ «ثبت…» ِ واحد */
    list: string
    /** کارتِ «…دریافتی»: آنچه واحدها ثبت کرده‌اند */
    received: string
    /** کارتِ «ایجاد…»: آنچه مدیر می‌فرستد */
    manage: string
    create: string
  }
> = {
  incidents: {
    feature: 'incidents',
    noun: 'حادثه',
    list: 'ثبت خسارات و حوادث',
    received: 'خسارات و حوادث دریافتی',
    manage: 'ایجاد خسارات و حوادث',
    create: 'ثبت خسارت یا حادثه',
  },
  complaints: {
    feature: 'complaints',
    noun: 'شکایت',
    list: 'ثبت شکایات',
    received: 'شکایات دریافتی',
    manage: 'ایجاد شکایات',
    create: 'ثبت شکایت',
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
  /** «مدیریت مجتمع»، «شما» یا نام و واحدِ ثبت‌کننده برای مدیر */
  sender: string
  mine: boolean
}

export interface CaseOptions {
  categories: Option[]
  severities: Option[]
  statuses: Option[]
  units: Option[]
  people: Option[]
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
    attachments: { id: number; name: string; hidden: boolean; isImage: boolean; url: string }[]
    // فقط مدیر
    assigneeIds?: number[]
    cost?: number | null
    adminNote?: string | null
    visibility?: string
    visibleUnitIds?: number[]
    visiblePeopleIds?: number[]
  }
  messages: CaseMessage[]
  history: { at: string | null; summary: string; note: string | null; actor: string | null }[]
  people: Option[]
  currency: string
  quickReplies: string[]
}

/** تا پنج فایل در یک درخواست: همه می‌مانند یا هیچ‌کدام */
export function uploadCaseFiles(box: CaseBox, id: number | string, files: File[]) {
  const form = new FormData()
  files.forEach((file) => form.append('attachments[]', file))
  return api<{ message: string }>(`/${box}/${encodeURIComponent(id)}/attachments`, {
    method: 'POST',
    body: form,
  })
}
