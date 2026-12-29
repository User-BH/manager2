import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Save } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { AudienceFields, CheckList, type Audience } from '@/shared/ui/DocumentUi'
import { Modal } from '@/shared/ui/Modal'
import { RialField, SelectField } from '@/shared/ui/Field'
import { useApiAction } from '@/shared/hooks/useAction'
import { promptText } from '@/shared/lib/alert'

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

/** خالی یعنی بی هزینه */
const costSchema = z.object({ cost: z.string().regex(/^\d{0,13}$/, 'هزینه را با عدد بنویسید') })

/** رسیدگیِ مدیر: وضعیت، مسئولانِ پیگیری، سیاستِ نمایش، یادداشت و هزینه. هر تغییر ردی در تاریخچه می‌گذارد. */
export function CaseManagement({ box, data }: { box: CaseBox; data: CaseDetail }) {
  const { incident, people } = data
  const { call, isBusy } = useApiAction()
  const [scope, setScope] = useState<string | null>(null)
  const [audience, setAudience] = useState<Audience>({
    units: incident.visibleUnitIds ?? [],
    people: incident.visiblePeopleIds ?? [],
  })
  const assigned = incident.assigneeIds ?? []
  // `null` یعنی همان که ثبت شده؛ آرایه یعنی فهرستِ «انتخاب مسئولین» باز است
  const [choosing, setChoosing] = useState<number[] | null>(null)
  const saved = incident.cost ? String(incident.cost) : ''
  const costForm = useForm({ resolver: zodResolver(costSchema), values: { cost: saved } })
  const cost = useWatch({ control: costForm.control, name: 'cost' })
  const picked = choosing ?? assigned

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
      title: 'تغییر وضعیت',
      text: 'توضیح اختیاری؛ در تاریخچه می‌ماند و ثبت‌کننده می‌بیند.',
      confirmLabel: 'ثبت',
    })
    if (note !== null) await change({ status, public_note: note || null })
  }

  async function addNote() {
    const note = await promptText({
      title: 'یادداشت مدیر',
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
          label="مسئول پیگیری"
          options={[
            { value: 'none', label: 'بدون مسئول' },
            { value: 'people', label: 'انتخاب مسئولین' },
          ]}
          value={choosing !== null || assigned.length > 0 ? 'people' : 'none'}
          disabled={isBusy}
          onChange={(e) => {
            if (e.target.value === 'people') return setChoosing(assigned)
            setChoosing(null)
            if (assigned.length > 0) void change({ assignee_ids: [] })
          }}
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
        <form
          className="flex items-start gap-2"
          onSubmit={(event) =>
            void costForm.handleSubmit((values) =>
              change({ cost: values.cost ? Number(values.cost) : null }),
            )(event)
          }
        >
          <div className="min-w-0 flex-1">
            <RialField
              label={`هزینه (${data.currency})`}
              placeholder="فقط عدد"
              maxLength={13}
              amount={cost}
              error={costForm.formState.errors.cost?.message}
              {...costForm.register('cost')}
            />
          </div>
          {cost !== saved && <SaveButton label="ثبت هزینه" busy={isBusy} />}
        </form>
      </div>
      {(choosing !== null || assigned.length > 0) && (
        <form
          className="mt-4 flex flex-col gap-3"
          onSubmit={(event) => {
            event.preventDefault()
            void change({ assignee_ids: picked }).then(
              (done) => done !== undefined && setChoosing(null),
            )
          }}
        >
          <CheckList
            label="مسئولان پیگیری"
            options={people}
            value={picked}
            onChange={setChoosing}
          />
          {choosing !== null && (
            <SaveButton label="ثبت مسئولین" busy={isBusy} disabled={choosing.length === 0} />
          )}
        </form>
      )}
      <div
        className="mt-3 flex flex-wrap items-center gap-2 text-small"
        style={{ color: 'var(--text-secondary)' }}
      >
        {incident.adminNote && <span>یادداشت: {incident.adminNote}</span>}
        <ActionButton label="یادداشت مدیر" onClick={() => void addNote()} />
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

function SaveButton({
  label,
  busy,
  disabled = false,
}: {
  label: string
  busy: boolean
  disabled?: boolean
}) {
  return (
    <button
      type="submit"
      disabled={busy || disabled}
      className="mt-6 flex h-11 shrink-0 items-center gap-1.5 self-start rounded-xl px-4 text-small font-bold text-white disabled:opacity-60"
      style={{ backgroundColor: 'var(--color-brand-500)' }}
    >
      {busy ? <Loader2 size={14} className="animate-spin" /> : <Save size={14} />}
      {label}
    </button>
  )
}
