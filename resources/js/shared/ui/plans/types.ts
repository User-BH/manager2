import type { PageMeta } from '@/shared/ui/Pager'

/** یک اشتراکِ مجتمع (`SubscriptionResource`) */
export interface SubscriptionRow {
  id: number
  plan: string
  planLabel: string
  status: string
  statusLabel: string
  method: string
  methodLabel: string
  amount: number
  amountLabel: string
  buyerName: string | null
  startsAt: string | null
  endsAt: string | null
  daysLeft: number
  trackingCode: string | null
  reviewNote: string | null
  hasReceipt: boolean
  createdAt: string
}

/** نوعِ مجتمع در خرید — همان دو نوعِ دامنه (`ComplexType`؛ Mixed-Use: INTENTIONALLY NOT BUILT) */
export type PlanComplexType = 'residential' | 'commercial'

export interface CurrentSubscription extends SubscriptionRow {
  tierLabel: string | null
  months: number
  paidUntil: string
  daysLeftTotal: number
}

/** پاسخِ `GET /subscription` (۱۳/۶) — فقط مدیرِ مجتمعِ فعال و حسابِ اولیه */
export interface AccountSettingsResponse {
  account: 'manager' | 'initial'
  complexName: string | null
  complexType: PlanComplexType | null
  complexTypeLabel: string | null
  currentPlan: string
  currentPlanLabel: string
  current: CurrentSubscription | null
  usage: { units: number; unitLimit: number | null } | null
  checkoutEnabled: boolean
  checkoutAction: string
  supportPhone: string
}

export interface PaymentHistoryRow {
  id: string
  planLabel: string
  tierLabel: string | null
  complexTypeLabel: string
  complexName: string | null
  /** ۱۶/۳: خریدِ اولیه، تمدید، تغییرِ پلن یا افزایشِ واحد (پاسخِ پیش از ۱۶/۳ ندارد) */
  kindLabel?: string
  units?: number | null
  months: number
  amountLabel: string
  date: string
  time: string
  status: string
  statusLabel: string
  trackingCode: string | null
}

export interface PaymentHistoryResponse {
  data: PaymentHistoryRow[]
  meta: PageMeta
}
