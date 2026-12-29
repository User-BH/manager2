import { useQuery } from '@tanstack/react-query'
import { Building2, Loader2, Lock, Trash2, UserX, Wallet } from 'lucide-react'
import { ErrorState } from '@/shared/ui/PageState'
import { FormSkeleton } from '@/shared/ui/Skeleton'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useDocumentTitle } from '@/shared/hooks'
import { useAction } from '@/shared/hooks/useAction'
import { useAuthStore } from '@/shared/stores/authStore'
import { useInformationSaved } from './useInformationSaved'
import { SchemaForm } from './SchemaForm'
import type { SchemaField } from './formSchema'

interface Response {
  fields: SchemaField[]
  values: Record<string, unknown>
  unitsPurchased: number | null
  information: { name: string; typeLabel: string }
  completion: { missing: string[] }
  derived: { units: number; owners: number; tenants: number }
}

/**
 * «اطلاعات مجتمع» (سندِ «مسکونی - مدیر» و «تجاری - مدیر»، بندِ ۱.۳؛ مرحلهٔ ۱۶ · فاز ۵). فرم از نوعِ مجتمع می‌آید؛ نوع و
 * تعدادِ واحد نوشتنی نیستند: نوع از خرید و تعداد از «تنظیمات اشتراک».
 */
export function ComplexInformationPage() {
  useDocumentTitle('اطلاعات مجتمع')
  const saved = useInformationSaved()
  const isFounder = useAuthStore((state) => state.user?.isFounder === true)
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.complexInformation.current(),
    queryFn: ({ signal }) => api<Response>('/complex/information', { signal }),
  })

  if (isLoading) return <FormSkeleton />
  if (error) return <ErrorState error={error} onRetry={() => void refetch()} />
  if (!data) return null

  const d = data.derived
  const facts: [string, string][] = [
    ['نوع مجتمع', data.information.typeLabel],
    ['تعداد واحد', formatNumber(data.unitsPurchased ?? d.units)],
    ['تعداد مالک', formatNumber(d.owners)],
    ['تعداد مستأجر', formatNumber(d.tenants)],
  ]

  return (
    <div className="flex flex-col gap-5">
      {isFounder && <DeleteComplexBox name={data.information.name} />}
      <SchemaForm
        title="اطلاعات مجتمع"
        description={
          data.completion.missing.length > 0
            ? 'تا فیلدهای الزامی را پر نکنید، فقط «نمای کلی» داشبورد در دسترس است.'
            : undefined
        }
        fields={data.fields}
        values={data.values}
        submitLabel="ذخیره اطلاعات مجتمع"
        onSave={async (body) => {
          const answer = await api<{ message: string }>('/complex/information', {
            method: 'PUT',
            body,
          })
          await saved()
          return answer
        }}
      >
        <section aria-label="اطلاعات خودکار مجتمع" className="flex flex-col gap-2">
          <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {facts.map(([label, value]) => (
              <div key={label} className="auto-fact rounded-xl px-3 py-2.5">
                <dt className="text-xs" style={{ color: 'var(--text-secondary)' }}>
                  {label}
                </dt>
                <dd className="text-base font-extrabold" style={{ color: 'var(--text-primary)' }}>
                  {value}
                </dd>
              </div>
            ))}
          </dl>
          <p
            className="flex items-center gap-1.5 text-small"
            style={{ color: 'var(--text-tertiary)' }}
          >
            <Lock size={13} className="shrink-0" />
            این چهار مورد خودکار پر می‌شوند و اینجا ویرایش نمی‌شوند.
          </p>
        </section>
      </SchemaForm>
    </div>
  )
}

/**
 * حذفِ مجتمع — فقط در داشبوردِ نخستین مدیرِ اصلی («جزئیات ۵»، بندِ ۳). پس از تأییدِ دوباره، داشبوردِ همه بسته می‌شود و خودِ
 * مدیر هم با بارِ تازه به داشبوردِ اولیه می‌رود.
 */
function DeleteComplexBox({ name }: { name: string }) {
  const { run, isBusy } = useAction()
  const remove = () =>
    run(() => api('/complex', { method: 'DELETE' }), {
      confirm: {
        title: `مجتمع «${name}» حذف شود؟`,
        text: 'داشبورد شما، مدیران دیگر و همه‌ی واحدهای این مجتمع بلافاصله حذف می‌شود و برگرداندنی نیست.',
        confirmLabel: 'بله، مجتمع حذف شود',
        danger: true,
      },
      errorFallback: 'حذف مجتمع ممکن نشد.',
      onDone: () => window.location.assign('/dashboard'),
    })

  const notes: [typeof UserX, string][] = [
    [
      UserX,
      'داشبورد شما، مدیران دیگر و همه‌ی واحدها همان لحظه حذف می‌شود؛ هر کس داخل مجتمع باشد به داشبورد اولیه می‌رود و دیگر آن را زیر آیکون آدمک نمی‌بیند.',
    ],
    [
      Wallet,
      'مدت باقی‌مانده‌ی اشتراک از بین می‌رود و مبلغی بازگردانده نمی‌شود. قبل از حذف، بدهی‌ها و پرداخت‌های در انتظار را تعیین تکلیف کنید و از اطلاعات خروجی بگیرید.',
    ],
    [
      Building2,
      'مجتمع حذف‌شده دوباره باز نمی‌شود، ولی حساب شما می‌ماند و هر وقت بخواهید مجتمع تازه‌ای می‌سازید. سابقه‌ی پرداخت‌ها فقط برای پیگیری نزد ساکنا نگه داشته می‌شود.',
    ],
  ]

  return (
    <section
      aria-label="حذف مجتمع"
      className="flex flex-col gap-4 rounded-2xl border p-5"
      style={{
        borderColor: 'color-mix(in srgb, var(--color-danger) 35%, transparent)',
        backgroundColor: 'color-mix(in srgb, var(--color-danger) 5%, var(--surface-base))',
      }}
    >
      <div className="flex flex-wrap items-center gap-3">
        <span
          className="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl"
          style={{
            color: 'var(--color-danger)',
            backgroundColor: 'color-mix(in srgb, var(--color-danger) 14%, transparent)',
          }}
        >
          <Trash2 size={20} />
        </span>
        <div className="min-w-0 flex-1 basis-60">
          <h2 className="text-base font-extrabold" style={{ color: 'var(--text-primary)' }}>
            حذف مجتمع
          </h2>
          <p className="text-small" style={{ color: 'var(--text-secondary)' }}>
            این امکان فقط برای شما، نخستین مدیر اصلی مجتمع، فعال است.
          </p>
        </div>
        <button
          type="button"
          disabled={isBusy}
          onClick={() => void remove()}
          className="flex items-center gap-2 rounded-xl px-5 py-2.5 text-sm font-bold text-white disabled:opacity-60 max-sm:w-full max-sm:justify-center"
          style={{ backgroundColor: 'var(--color-danger-600)' }}
        >
          {isBusy ? <Loader2 size={15} className="animate-spin" /> : <Trash2 size={15} />}
          حذف مجتمع
        </button>
      </div>
      <ul className="grid gap-3 md:grid-cols-3">
        {notes.map(([Icon, text]) => (
          <li
            key={text}
            className="flex gap-2.5 rounded-xl p-3 text-small leading-6"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
          >
            <Icon
              size={16}
              className="mt-1 shrink-0"
              style={{ color: 'var(--color-danger)' }}
              aria-hidden
            />
            {text}
          </li>
        ))}
      </ul>
    </section>
  )
}
