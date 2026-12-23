import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Card } from '@/shared/ui/Card'
import { AudienceFields, type Audience } from '@/shared/ui/DocumentUi'
import { Modal } from '@/shared/ui/Modal'
import { SelectField } from '@/shared/ui/Field'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { promptText } from '@/shared/lib/alert'
import { formatMoney } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { ActionButton } from '../communityParts'
import type { CaseBox, CaseDetail } from './caseData'

const STATUSES = [
  { value: 'registered', label: 'ثبت‌شده' },
  { value: 'under_review', label: 'در حال بررسی' },
  { value: 'resolved', label: 'حل‌شده' },
]

const VISIBILITIES = [
  { value: 'managers', label: 'فقط مدیران و ثبت‌کننده' },
  { value: 'units', label: 'واحدهای مشخص' },
  { value: 'people', label: 'افراد مشخص' },
  { value: 'all', label: 'همه‌ی اعضا' },
]

/** رسیدگیِ مدیر: وضعیت، مسئولِ پیگیری، سیاستِ نمایش، یادداشت و هزینه‌ی مرتبط. هر تغییر ردی در تاریخچه می‌گذارد. */
export function CaseManagement({ box, data }: { box: CaseBox; data: CaseDetail }) {
  const { incident, managers } = data
  const { call, isBusy } = useApiAction()
  const [scope, setScope] = useState<string | null>(null)
  const [audience, setAudience] = useState<Audience>({
    units: incident.visibleUnitIds ?? [],
    people: incident.visiblePeopleIds ?? [],
  })
  const expenses = useQuery({
    queryKey: queryKeys.operations.expenseOptions(),
    queryFn: ({ signal }) =>
      api<{ data: { id: number; title: string; amount: number }[] }>('/services/expense-options', {
        signal,
      }),
    enabled: incident.canLinkExpense === true,
  })

  const change = (body: Record<string, unknown>) =>
    call(
      `/${box}/${incident.id}`,
      { method: 'PATCH', body },
      {
        success: 'تغییر ثبت شد.',
        errorFallback: 'تغییر ممکن نشد.',
        invalidate: [queryKeys.operations.all()],
      },
    )

  async function changeStatus(status: string) {
    const note = await promptText({
      title: 'تغییرِ وضعیت',
      text: 'توضیحِ اختیاری؛ در تاریخچه می‌ماند و ثبت‌کننده می‌بیند.',
      confirmLabel: 'ثبت',
    })
    if (note !== null) await change({ status, public_note: note || null })
  }

  async function addNote() {
    const note = await promptText({
      title: 'یادداشتِ مدیر',
      text: 'فقط مدیران می‌بینند.',
      defaultValue: incident.adminNote ?? '',
      confirmLabel: 'ثبت',
    })
    if (note !== null) await change({ admin_note: note || null })
  }

  return (
    <Card title="رسیدگی">
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <SelectField
          label="وضعیت"
          options={STATUSES}
          value={incident.status}
          disabled={isBusy}
          onChange={(e) => void changeStatus(e.target.value)}
        />
        <SelectField
          label="مسئولِ پیگیری"
          placeholder="بی مسئول"
          options={managers}
          value={incident.assigneeId ?? ''}
          disabled={isBusy}
          onChange={(e) =>
            void change({ assignee_id: e.target.value ? Number(e.target.value) : null })
          }
        />
        {!incident.fromManager && (
          <SelectField
            label="چه کسانی ببینند"
            options={VISIBILITIES}
            value={incident.visibility}
            disabled={isBusy}
            onChange={(e) =>
              e.target.value === 'units' || e.target.value === 'people'
                ? setScope(e.target.value)
                : void change({ visibility: e.target.value })
            }
          />
        )}
        {incident.canLinkExpense && (
          <SelectField
            label="هزینه‌ی ثبت‌شده‌ی مرتبط"
            placeholder="بی هزینه"
            options={(expenses.data?.data ?? []).map((e) => ({
              value: e.id,
              label: `${e.title} (${formatMoney(e.amount)})`,
            }))}
            value={incident.expenseId ?? ''}
            disabled={isBusy}
            onChange={(e) =>
              void change({ expense_id: e.target.value ? Number(e.target.value) : null })
            }
          />
        )}
      </div>
      <div
        className="mt-3 flex flex-wrap items-center gap-2 text-small"
        style={{ color: 'var(--text-secondary)' }}
      >
        {incident.adminNote && <span>یادداشت: {incident.adminNote}</span>}
        <ActionButton label="یادداشتِ مدیر" onClick={() => void addNote()} />
      </div>

      {scope !== null && (
        <Modal open title="چه کسانی ببینند؟" onClose={() => setScope(null)}>
          <div className="flex flex-col gap-4">
            <AudienceFields scope={scope} value={audience} onChange={setAudience} />
            <button
              type="button"
              disabled={
                isBusy || (scope === 'units' ? audience.units : audience.people).length === 0
              }
              onClick={() =>
                void change({
                  visibility: scope,
                  unit_ids: scope === 'units' ? audience.units : [],
                  user_ids: scope === 'people' ? audience.people : [],
                }).then((saved) => {
                  if (saved !== undefined) setScope(null)
                })
              }
              className="rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              ثبت
            </button>
          </div>
        </Modal>
      )}
    </Card>
  )
}
