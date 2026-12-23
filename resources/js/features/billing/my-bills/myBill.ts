import type { BillStatus } from '@/shared/types'
import type { PageMeta } from '@/shared/ui/Pager'

/** صورت‌حسابِ خودِ واحد — `BillResource` */
export interface MyBill {
  id: number
  name: string
  description: string | null
  issuedAt: string | null
  unitLabel: string
  periodLabel: string
  penaltyAmount: number
  totalAmount: number
  paidAmount: number
  remaining: number
  isOverdue: boolean
  status: BillStatus
  statusLabel: string
  dueDate: string | null
  pdfUrl: string
  payPath: string
  /** رسیدی فرستاده که مدیر هنوز ندیده */
  receiptWaiting: boolean
}

export interface MyBillsResponse {
  data: MyBill[]
  meta: PageMeta
  currency: string
  totalDebt: number
  onlineEnabled: boolean
  /** مبلغی که مجتمع باید به خودِ کاربر برگرداند (۲۰۲۶-۱۰-۳۱، جایگزینِ کیف) */
  refundsOwed: { id: number; amount: number; reasonLabel: string; createdAt: string | null }[]
}
