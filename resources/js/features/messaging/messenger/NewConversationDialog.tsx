import { useController, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2 } from 'lucide-react'
import { z } from 'zod'
import { Modal } from '@/shared/ui/Modal'
import { CheckList } from '@/shared/ui/DocumentUi'
import { SelectField, TextField } from '@/shared/ui/Field'
import { api } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { CheckTile } from './CheckTile'
import type { ConversationSummary } from './types'

const schema = z
  .object({
    type: z.enum(['user', 'group', 'people']),
    userId: z.string(),
    title: z.string().trim().max(120, 'نام حداکثر ۱۲۰ کاراکتر است.'),
    unitIds: z.array(z.number()),
    peopleIds: z.array(z.number()),
    membersCanPost: z.boolean(),
  })
  .superRefine((values, ctx) => {
    if (values.type === 'user' && !values.userId) {
      ctx.addIssue({ code: 'custom', path: ['userId'], message: 'عضو را انتخاب کنید.' })
    }
    if (values.type !== 'user' && !values.title) {
      ctx.addIssue({ code: 'custom', path: ['title'], message: 'نام گروه را بنویسید.' })
    }
    if (values.type === 'group' && values.unitIds.length === 0) {
      ctx.addIssue({ code: 'custom', path: ['unitIds'], message: 'حداقل یک واحد انتخاب کنید.' })
    }
    if (values.type === 'people' && values.peopleIds.length === 0) {
      ctx.addIssue({ code: 'custom', path: ['peopleIds'], message: 'حداقل یک نفر انتخاب کنید.' })
    }
  })

type Values = z.infer<typeof schema>

/**
 * شروعِ گفت‌وگو — فقط مدیریت (مرحلهٔ ۶ · فاز ۱۲): گفت‌وگوی خصوصی با **یک عضو** (۱۰/۹؛ اگر هست، همان باز
 * می‌شود)، گروهی از واحدها، یا گروهی از افرادِ نام‌برده («جزئیات ۶»، بندِ ۲). مالک و مستأجرِ یک واحد هر کدام گفت‌وگوی خودشان را دارند (بندِ ۳۷).
 *
 * ⚠️ اعضای گروه پس از ساخت عوض نمی‌شوند؛ این در خودِ فرم گفته می‌شود.
 */
export function NewConversationDialog({
  units,
  members,
  onClose,
  onCreated,
}: {
  units: { id: number; label: string }[]
  members: { id: number; label: string }[]
  onClose: () => void
  onCreated: (conversation: ConversationSummary) => void
}) {
  const {
    register,
    handleSubmit,
    control,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      type: 'user',
      userId: '',
      title: '',
      unitIds: [],
      peopleIds: [],
      membersCanPost: true,
    },
  })

  const type = useWatch({ control, name: 'type' })
  const unitIds = useController({ control, name: 'unitIds' }).field
  const peopleIds = useController({ control, name: 'peopleIds' }).field
  const posting = useController({ control, name: 'membersCanPost' }).field

  async function submit(values: Values) {
    try {
      const { conversation } = await api<{ conversation: ConversationSummary }>(
        '/messenger/conversations',
        {
          method: 'POST',
          body:
            values.type === 'user'
              ? { type: 'user', user_id: Number(values.userId) }
              : {
                  type: 'group',
                  title: values.title,
                  ...(values.type === 'group'
                    ? { unit_ids: values.unitIds }
                    : { user_ids: values.peopleIds }),
                  members_can_post: values.membersCanPost,
                },
        },
      )
      onCreated(conversation)
    } catch (error) {
      alertError(error, 'ساخت گفت‌وگو ممکن نشد.')
    }
  }

  return (
    <Modal open title="گفت‌وگوی جدید" onClose={onClose}>
      <form onSubmit={handleSubmit(submit)} className="flex flex-col gap-4 p-5">
        <SelectField
          label="نوع"
          options={[
            { value: 'user', label: 'خصوصی با یک عضو' },
            { value: 'group', label: 'گروهی از واحدها' },
            { value: 'people', label: 'گروهی از افراد' },
          ]}
          {...register('type')}
        />

        {type === 'user' ? (
          <SelectField
            label="عضو"
            placeholder="انتخاب کنید"
            options={members.map((m) => ({ value: String(m.id), label: m.label }))}
            error={errors.userId?.message}
            {...register('userId')}
          />
        ) : (
          <>
            <TextField label="نام گروه" error={errors.title?.message} {...register('title')} />
            <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
              اعضای گروه بعد از ساخت عوض نمی‌شوند؛ خود گروه را هر وقت بخواهید می‌توانید حذف کنید.
            </p>
            {type === 'group' ? (
              <CheckList
                key="units"
                label="واحدها"
                options={units.map((unit) => ({ value: unit.id, label: unit.label }))}
                value={unitIds.value}
                onChange={unitIds.onChange}
                error={errors.unitIds?.message}
              />
            ) : (
              <CheckList
                key="people"
                label="افراد"
                options={members.map((member) => ({ value: member.id, label: member.label }))}
                value={peopleIds.value}
                onChange={peopleIds.onChange}
                error={errors.peopleIds?.message}
              />
            )}
            <CheckTile
              label="اعضا هم بنویسند"
              checked={posting.value}
              onChange={posting.onChange}
            />
          </>
        )}

        <div className="flex justify-end gap-2">
          <button
            type="button"
            onClick={onClose}
            className="rounded-xl border px-4 py-2 text-small"
            style={{ borderColor: 'var(--border-subtle)', color: 'var(--text-secondary)' }}
          >
            انصراف
          </button>
          <button
            type="submit"
            disabled={isSubmitting}
            className="flex items-center gap-2 rounded-xl px-4 py-2 text-small font-semibold text-white disabled:opacity-50"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {isSubmitting && <Loader2 size={16} className="animate-spin" />}
            {type === 'user' ? 'باز کن' : 'ساخت گروه'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
