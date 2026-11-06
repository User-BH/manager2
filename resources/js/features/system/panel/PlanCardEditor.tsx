import { useEffect, useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { Check, ChevronDown, ChevronUp, Loader2, Save, X } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { TextField } from '@/shared/ui/Field'
import { api, ApiError } from '@/shared/lib/api'
import { alertError, confirmAction, toastSuccess } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'

interface Version {
  id: number
  number: number
  status: string
  title: string
  description: string | null
  badge: string | null
  items: string[]
  sortOrder: number
  note: string | null
  publishedBy: string | null
  publishedAt: string | null
}

interface CardData {
  plan: {
    id: number
    name: string
    description: string | null
    tierLabel: string | null
    sortOrder: number
  }
  options: { key: string; label: string }[]
  draft: Version | null
  published: Version | null
  current: string[]
  versions: Version[]
}

const schema = z.object({
  title: z.string().trim().min(2, 'عنوان را بنویسید').max(100),
  description: z.string().max(500).optional(),
  badge: z.string().max(40).optional(),
  sort_order: z.string().optional(),
  note: z.string().max(255).optional(),
})

type Values = z.infer<typeof schema>

/**
 * متنِ کارتِ پلن (۱۴/۹؛ سند ۸–۱۱): ویرایش، پیش‌نمایش، انتشار و تاریخچه. قابلیت فقط از همان چیزی است که پلن واقعاً دارد. حذفِ یک سطر از کارت دسترسیِ مشترکی را عوض نمی‌کند و قیمت جدا در
 * فرمِ پلن است.
 */
export function PlanCardEditor({ planId, onClose }: { planId: number; onClose: () => void }) {
  const client = useQueryClient()
  const [items, setItems] = useState<string[]>([])
  const key = queryKeys.platform.list(`plan-card:${planId}`, 1)
  const { data } = useQuery({
    queryKey: key,
    queryFn: ({ signal }) => api<CardData>(`/system/plans/${planId}/card`, { signal }),
  })
  const {
    register,
    control,
    reset,
    setError,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({ resolver: zodResolver(schema), defaultValues: { title: '' } })
  const title = useWatch({ control, name: 'title' })
  const description = useWatch({ control, name: 'description' })
  const badge = useWatch({ control, name: 'badge' })

  useEffect(() => {
    if (!data) return
    const base = data.draft ?? data.published
    reset({
      title: base?.title ?? data.plan.name,
      description: base?.description ?? data.plan.description ?? '',
      badge: base?.badge ?? '',
      sort_order: String(base?.sortOrder ?? data.plan.sortOrder),
      note: '',
    })
    // eslint-disable-next-line react-hooks/set-state-in-effect -- پرکردنِ فرم از پاسخِ سرور
    setItems(base?.items ?? data.options.map((option) => option.key))
  }, [data, reset])

  const labels = new Map(data?.options.map((option) => [option.key, option.label]))
  const missing = data?.options.filter((option) => !items.includes(option.key)) ?? []

  function move(index: number, by: number) {
    const next = [...items]
    const [row] = next.splice(index, 1)
    next.splice(index + by, 0, row)
    setItems(next)
  }

  async function onSubmit(values: Values) {
    try {
      const res = await api<{ message: string }>(`/system/plans/${planId}/card`, {
        method: 'PUT',
        body: {
          title: values.title,
          description: values.description || null,
          badge: values.badge || null,
          note: values.note || null,
          sort_order: values.sort_order ? Number(values.sort_order) : null,
          items,
        },
      })
      toastSuccess(res.message)
      void client.invalidateQueries({ queryKey: key })
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0) {
        for (const [field, messages] of Object.entries(err.errors)) {
          setError(field as keyof Values, { message: messages[0] })
        }
        return
      }
      alertError(err, 'ذخیره‌ی پیش‌نویس ممکن نشد.')
    }
  }

  async function publish() {
    const ok = await confirmAction({
      title: 'انتشارِ کارت',
      text: 'خریداران از همین لحظه این کارت را می‌بینند. دسترسیِ مشترکان و قیمتِ سفارش‌های گذشته عوض نمی‌شود.',
      confirmLabel: 'انتشار',
    })
    if (!ok) return
    try {
      const res = await api<{ message: string }>(`/system/plans/${planId}/card/publish`, {
        method: 'POST',
      })
      toastSuccess(res.message)
      void client.invalidateQueries({ queryKey: key })
      void client.invalidateQueries({ queryKey: queryKeys.system.plans() })
    } catch (err) {
      alertError(err, 'انتشار ممکن نشد.')
    }
  }

  return (
    <Modal open title={`کارتِ ${data?.plan.name ?? 'پلن'}`} onClose={onClose}>
      {data && data.options.length === 0 ? (
        <p className="text-small" style={{ color: 'var(--text-secondary)' }}>
          این پلنِ قدیمی سطح ندارد و کارتش از فهرستِ ویژگی‌های خودش می‌آید.
        </p>
      ) : (
        <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3 text-small">
          <TextField label="عنوان کارت" error={errors.title?.message} {...register('title')} />
          <TextField label="توضیح (اختیاری)" {...register('description')} />
          <TextField label="نشان، مثلاً پیشنهادی (اختیاری)" {...register('badge')} />
          <TextField label="ترتیب نمایش" type="number" {...register('sort_order')} />

          <fieldset className="flex flex-col gap-1.5">
            <legend className="mb-1 font-semibold" style={{ color: 'var(--text-secondary)' }}>
              قابلیت‌های روی کارت
            </legend>
            <ul aria-label="قابلیت‌های کارت" className="flex flex-col gap-1">
              {items.map((item, index) => (
                <li
                  key={item}
                  className="flex items-center gap-1 rounded-lg px-2 py-1"
                  style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
                >
                  <span className="flex-1">{labels.get(item) ?? item}</span>
                  <button
                    type="button"
                    aria-label={`بالا بردن ${labels.get(item)}`}
                    disabled={index === 0}
                    onClick={() => move(index, -1)}
                    className="disabled:opacity-30"
                  >
                    <ChevronUp size={13} />
                  </button>
                  <button
                    type="button"
                    aria-label={`پایین بردن ${labels.get(item)}`}
                    disabled={index === items.length - 1}
                    onClick={() => move(index, 1)}
                    className="disabled:opacity-30"
                  >
                    <ChevronDown size={13} />
                  </button>
                  <button
                    type="button"
                    aria-label={`برداشتن ${labels.get(item)}`}
                    onClick={() => setItems(items.filter((row) => row !== item))}
                  >
                    <X size={13} />
                  </button>
                </li>
              ))}
            </ul>
            {missing.length > 0 && (
              <div className="flex flex-wrap gap-1">
                {missing.map((option) => (
                  <button
                    key={option.key}
                    type="button"
                    onClick={() => setItems([...items, option.key])}
                    className="rounded-lg border px-2 py-0.5"
                    style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
                  >
                    + {option.label}
                  </button>
                ))}
              </div>
            )}
            <p className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
              برداشتن از کارت فقط نمایش را عوض می‌کند؛ دسترسیِ واقعی از سطحِ پلن می‌آید.
            </p>
          </fieldset>

          <TextField label="یادداشتِ این نسخه (اختیاری)" {...register('note')} />

          <section
            aria-label="پیش‌نمایش"
            className="flex flex-col gap-1 rounded-xl border p-3"
            style={{ borderColor: 'var(--border-default)' }}
          >
            <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
              پیش‌نمایشِ کارت
            </span>
            <strong style={{ color: 'var(--text-primary)' }}>
              {title} {badge && `· ${badge}`}
            </strong>
            {description && <span style={{ color: 'var(--text-secondary)' }}>{description}</span>}
            {items.map((item) => (
              <span
                key={item}
                className="flex items-center gap-1.5"
                style={{ color: 'var(--text-primary)' }}
              >
                <Check size={13} style={{ color: 'var(--state-success)' }} />
                {labels.get(item) ?? item}
              </span>
            ))}
          </section>

          <div className="flex gap-2">
            <button
              type="submit"
              disabled={isSubmitting}
              className="flex flex-1 items-center justify-center gap-2 rounded-xl border py-2.5 font-semibold disabled:opacity-60"
              style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
            >
              {isSubmitting ? <Loader2 size={14} className="animate-spin" /> : <Save size={14} />}
              ذخیره‌ی پیش‌نویس
            </button>
            <button
              type="button"
              disabled={!data?.draft}
              onClick={() => void publish()}
              className="flex-1 rounded-xl py-2.5 font-bold text-white disabled:opacity-50"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              انتشار
            </button>
          </div>

          {data && data.versions.length > 0 && (
            <ul
              aria-label="تاریخچه‌ی نسخه‌ها"
              className="flex flex-col gap-1 text-tiny"
              style={{ color: 'var(--text-tertiary)' }}
            >
              {data.versions.map((version) => (
                <li key={version.id}>
                  نسخه‌ی {formatNumber(version.number)} ·{' '}
                  {
                    { draft: 'پیش‌نویس', published: 'منتشرشده', archived: 'بایگانی' }[
                      version.status
                    ]
                  }
                  {version.publishedAt && ` · ${version.publishedAt}`}
                  {version.publishedBy && ` · ${version.publishedBy}`}
                  {version.note && ` · ${version.note}`}
                </li>
              ))}
            </ul>
          )}
        </form>
      )}
    </Modal>
  )
}
