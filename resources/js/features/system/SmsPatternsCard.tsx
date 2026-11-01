import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Copy, Loader2, Save } from 'lucide-react'
import { z } from 'zod'
import { Card } from '@/shared/ui/Card'
import { api, ApiError } from '@/shared/lib/api'
import { toastSuccess } from '@/shared/lib/alert'
import { copyText } from '@/shared/lib/clipboard'

export interface SmsTemplateRow {
  key: string
  title: string
  kind: 'manager' | 'event'
  body: string
  patternCode: string
  variables: { name: string; label: string; panelName: string }[]
}

/**
 * الگوهای پیامک (۱۴، د-۸) — هر کدام پترنِ جدا، دقیقاً مثلِ «کد پترن» و «نام متغیر» ِ پیامکِ ورود. متن را عیناً در پنل
 * ثبت کنید (متغیرها با `%نام%`)، پس از تأییدِ پنل کدِ پترن را این‌جا بنویسید؛ اگر متغیری را در پنل نامِ دیگری
 * گذاشته‌اید، همان را کنارش بنویسید. الگوی بی کد همان متن را پیامکِ معمولی می‌فرستد.
 */
const patternsSchema = z.object({
  templates: z.record(
    z.string(),
    z.object({
      code: z.string().max(50, 'کد پترن حداکثر ۵۰ نویسه است'),
      variables: z.record(
        z.string(),
        z
          .string()
          .max(50, 'نام متغیر حداکثر ۵۰ نویسه است')
          .regex(/^[A-Za-z0-9_]*$/, 'فقط حروف لاتین، رقم و _'),
      ),
    }),
  ),
})
type PatternsValues = z.infer<typeof patternsSchema>

export function SmsPatternsCard({ templates }: { templates: SmsTemplateRow[] }) {
  const [formError, setFormError] = useState<string | null>(null)
  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<PatternsValues>({
    resolver: zodResolver(patternsSchema),
    defaultValues: {
      templates: Object.fromEntries(
        templates.map((t) => [
          t.key,
          {
            code: t.patternCode,
            variables: Object.fromEntries(t.variables.map((v) => [v.name, v.panelName])),
          },
        ]),
      ),
    },
  })

  async function onSubmit(values: PatternsValues) {
    setFormError(null)
    try {
      await api('/system/sms/patterns', { method: 'PUT', body: values })
      toastSuccess('پترن‌های پیامک ذخیره شد.')
    } catch (err) {
      setFormError(err instanceof ApiError ? err.message : 'ذخیره ناموفق بود.')
    }
  }

  const groups: { kind: SmsTemplateRow['kind']; title: string }[] = [
    { kind: 'manager', title: 'الگوهای مدیر به ساکنان' },
    { kind: 'event', title: 'پیامک‌های خودکارِ سامانه' },
  ]

  return (
    <Card
      title="الگوهای پیامک (پترن)"
      subtitle="هر الگو پترنِ جدا در پنل؛ متن را عیناً ثبت کنید و کدِ پترن را این‌جا بنویسید"
      delay={0.04}
    >
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-6" noValidate>
        {groups.map((group) => (
          <section key={group.kind} className="flex flex-col gap-3">
            <h3 className="text-[13px] font-bold" style={{ color: 'var(--text-secondary)' }}>
              {group.title}
            </h3>
            {templates
              .filter((t) => t.kind === group.kind)
              .map((t) => (
                <div
                  key={t.key}
                  data-template={t.key}
                  className="flex flex-col gap-3 rounded-2xl border p-4"
                  style={{ borderColor: 'var(--border-subtle)' }}
                >
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <span
                      className="text-[13.5px] font-bold"
                      style={{ color: 'var(--text-primary)' }}
                    >
                      {t.title}
                    </span>
                    <button
                      type="button"
                      onClick={() =>
                        void copyText(t.body).then((ok) => ok && toastSuccess('متنِ پترن کپی شد.'))
                      }
                      className="flex items-center gap-1 text-[12px]"
                      style={{ color: 'var(--color-brand-600)' }}
                    >
                      <Copy size={13} />
                      کپیِ متنِ پترن
                    </button>
                  </div>
                  <pre
                    className="whitespace-pre-wrap rounded-xl px-3 py-2 text-[12.5px] leading-6"
                    style={{
                      backgroundColor: 'var(--surface-sunken)',
                      color: 'var(--text-primary)',
                    }}
                    dir="rtl"
                  >
                    {t.body}
                  </pre>
                  <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <label className="flex flex-col gap-1 text-[12px]">
                      <span style={{ color: 'var(--text-secondary)' }}>کد پترن</span>
                      <input
                        {...register(`templates.${t.key}.code`)}
                        className="field"
                        dir="ltr"
                        placeholder="خالی = پیامک معمولی"
                      />
                      {errors.templates?.[t.key]?.code && (
                        <span role="alert" style={{ color: 'var(--color-danger)' }}>
                          {errors.templates[t.key]?.code?.message}
                        </span>
                      )}
                    </label>
                    {t.variables.map((v) => (
                      <label key={v.name} className="flex flex-col gap-1 text-[12px]">
                        <span style={{ color: 'var(--text-secondary)' }}>
                          نام متغیرِ «{v.label}» در پترن
                        </span>
                        <input
                          {...register(`templates.${t.key}.variables.${v.name}`)}
                          className="field"
                          dir="ltr"
                          placeholder={v.name}
                        />
                      </label>
                    ))}
                  </div>
                </div>
              ))}
          </section>
        ))}

        {formError && (
          <p role="alert" className="text-sm" style={{ color: 'var(--color-danger)' }}>
            {formError}
          </p>
        )}

        <button
          type="submit"
          disabled={isSubmitting}
          className="flex items-center gap-1.5 self-start rounded-xl px-4 py-2.5 text-[13px] font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {isSubmitting ? <Loader2 size={15} className="animate-spin" /> : <Save size={15} />}
          ذخیره‌ی پترن‌ها
        </button>
      </form>
    </Card>
  )
}
