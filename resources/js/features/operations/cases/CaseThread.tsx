import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Loader2, Send } from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { SelectField, TextAreaField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'
import type { CaseBox, CaseDetail } from './caseData'

const schema = z.object({ body: z.string().max(2000, 'متن بیش از حد طولانی است') })

type Values = z.infer<typeof schema>

/**
 * گفت‌وگوی ثبت‌کننده (یا هر گیرنده) با مدیر (۱۶/۱۰؛ «با یک سری کلمات و تگ‌های آماده جواب آن فرد را داد»). در موردی که مدیر برای
 * چند نفر فرستاده، هر گیرنده گفت‌وگوی جدای خودش را دارد و مدیر یکی را برمی‌گزیند.
 */
export function CaseThread({ box, data }: { box: CaseBox; data: CaseDetail }) {
  const client = useQueryClient()
  const { incident, quickReplies } = data
  const manage = incident.visibility !== undefined
  const people = [...new Map(data.messages.map((m) => [m.memberId, m.member])).entries()].filter(
    (entry): entry is [number, string] => entry[0] !== null,
  )
  const choosing = manage && incident.fromManager
  const [chosen, setChosen] = useState<number | null>(null)
  const member = choosing ? (chosen ?? people.at(-1)?.[0] ?? null) : null
  const messages = choosing ? data.messages.filter((m) => m.memberId === member) : data.messages
  const [tags, setTags] = useState<string[]>([])
  const {
    register,
    reset,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({ resolver: zodResolver(schema), defaultValues: { body: '' } })

  async function onSubmit({ body }: Values) {
    if (body.trim() === '' && tags.length === 0) {
      setError('body', {
        message: manage ? 'متن بنویسید یا یک پاسخ آماده انتخاب کنید' : 'متن را بنویسید',
      })
      return
    }
    try {
      await api(`/${box}/${incident.id}/messages`, {
        method: 'POST',
        body: { body: body.trim() || null, ...(manage && { tags }), member_id: member },
      })
      reset()
      setTags([])
      void client.invalidateQueries({ queryKey: queryKeys.operations.all() })
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        setError('body', { message: Object.values(error.errors)[0][0] })
        return
      }
      alertError(error, 'فرستادنِ پیام ممکن نشد.')
    }
  }

  return (
    <Card title={manage ? 'گفت‌وگو' : 'گفت‌وگو با مدیر'}>
      <div className="flex flex-col gap-4">
        {choosing && people.length > 1 && (
          <SelectField
            label="گفت‌وگو با"
            options={people.map(([value, label]) => ({ value, label }))}
            value={member ?? ''}
            onChange={(e) => setChosen(Number(e.target.value))}
          />
        )}
        {messages.length === 0 && (
          <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
            {choosing ? 'هنوز گیرنده‌ای پاسخ نداده است.' : 'هنوز پیامی نیست.'}
          </p>
        )}
        <ol aria-label="گفت‌وگو" className="flex flex-col gap-2.5">
          {messages.map((m) => {
            const side = manage ? m.byManager : m.mine
            return (
              <li
                key={m.id}
                className={`flex max-w-[85%] flex-col gap-1.5 rounded-2xl px-4 py-3 text-small ${side ? 'self-start' : 'self-end'}`}
                style={{
                  backgroundColor: side
                    ? 'color-mix(in srgb, var(--color-brand-500) 14%, var(--surface-base))'
                    : 'var(--surface-sunken)',
                  color: 'var(--text-primary)',
                }}
              >
                <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  {m.author} · {m.at}
                </span>
                {m.tags.length > 0 && (
                  <span className="flex flex-wrap gap-1.5">
                    {m.tags.map((tag) => (
                      <span
                        key={tag}
                        className="rounded-full px-2.5 py-1 text-tiny font-bold text-white"
                        style={{ backgroundColor: 'var(--color-brand-500)' }}
                      >
                        {tag}
                      </span>
                    ))}
                  </span>
                )}
                {m.body && <span className="whitespace-pre-line leading-7">{m.body}</span>}
              </li>
            )
          })}
        </ol>

        {incident.canWrite && !(choosing && member === null) && (
          <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
            {manage && quickReplies.length > 0 && (
              <div role="group" aria-label="پاسخ‌های آماده" className="flex flex-wrap gap-2">
                {quickReplies.map((tag) => {
                  const on = tags.includes(tag)
                  return (
                    <button
                      key={tag}
                      type="button"
                      aria-pressed={on}
                      onClick={() => setTags(on ? tags.filter((t) => t !== tag) : [...tags, tag])}
                      className="min-h-9 rounded-full border px-3 py-1.5 text-small font-semibold"
                      style={{
                        borderColor: on ? 'var(--color-brand-500)' : 'var(--border-default)',
                        backgroundColor: on ? 'var(--color-brand-500)' : 'transparent',
                        color: on ? 'white' : 'var(--text-secondary)',
                      }}
                    >
                      {tag}
                    </button>
                  )
                })}
              </div>
            )}
            <TextAreaField
              label={manage ? 'پاسخ' : 'پیام شما'}
              rows={3}
              error={errors.body?.message}
              {...register('body')}
            />
            <button
              type="submit"
              disabled={isSubmitting}
              className="flex items-center justify-center gap-2 self-start rounded-xl px-6 py-2.5 text-body font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Send size={15} />}
              ارسال
            </button>
          </form>
        )}
      </div>
    </Card>
  )
}
