import { Building2, UserRound } from 'lucide-react'
import type { CaseRow } from './caseData'

/** «از طرفِ …»: پررنگ و رنگی، تا در یک نگاه معلوم باشد مورد از مدیر آمده یا از یک واحد («جزئیات ۶»، بندِ ۷) */
export function CaseSender({ row }: { row: Pick<CaseRow, 'sender' | 'fromManager'> }) {
  const Icon = row.fromManager ? Building2 : UserRound
  const tone = row.fromManager ? 'info' : 'neutral'
  return (
    <span
      className="mt-1.5 inline-flex max-w-full items-center gap-1.5 rounded-lg px-2.5 py-1 text-small font-bold"
      style={{ backgroundColor: `var(--tone-${tone}-bg)`, color: `var(--tone-${tone}-fg)` }}
    >
      <Icon size={14} className="shrink-0" aria-hidden />
      <span className="min-w-0 break-words">از طرف: {row.sender}</span>
    </span>
  )
}
