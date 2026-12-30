/* تکه‌های مشترکِ امورِ عمومی (۱۶/۱۰): مجوز، امتیاز، هفته‌ی کاری و فایل‌ها. */
import { useState, type ReactNode } from 'react'
import { Award, Download, FileText, Loader2, Paperclip, Trash2, Upload, X } from 'lucide-react'
import { TimeField } from '@/shared/ui/JalaliDatePicker'
import { EmptyState } from '@/shared/ui/PageState'
import { UploadProgress } from '@/shared/ui/UploadProgress'
import { UpgradeNotice, useEntitlement, type EntitlementKey } from '@/shared/layout/DashboardGuards'
import { isUploadCancelled, useUpload } from '@/shared/hooks/useUpload'
import { useApiAction } from '@/shared/hooks/useAction'
import { useAuth } from '@/shared/stores/authStore'
import { api } from '@/shared/lib/api'
import { alertError, promptText } from '@/shared/lib/alert'
import { formatNumber } from '@/shared/lib/format'
import { acceptFor, uploadProblem } from '@/shared/lib/upload'

/** مدیرِ اصلی، یا مدیرِ فرعی با همین مجوز؛ فقط برای نمایش — سرور همان را با `manager:<مجوز>` می‌سنجد */
export function useManages(permission: string): boolean {
  const { user } = useAuth()
  return (
    user?.role === 'complex_admin' ||
    user?.role === 'super_admin' ||
    (user?.managerPermissions?.includes(permission) ?? false)
  )
}

/** صفحه‌ی «ایجاد…» با نشانیِ مستقیم هم فقط برای صاحبِ مجوز باز می‌شود */
export function ManageGate({ permission, children }: { permission: string; children: ReactNode }) {
  return useManages(permission) ? (
    children
  ) : (
    <EmptyState
      message="این بخش برای شما باز نیست."
      hint="مدیر مجتمع می‌تواند این کار را به شما بسپارد."
    />
  )
}

export function FeatureGate({
  feature,
  label,
  children,
}: {
  feature: EntitlementKey
  label: string
  children: ReactNode
}) {
  const { user } = useAuth()
  return useEntitlement(feature) ? (
    children
  ) : (
    <UpgradeNotice feature={feature} label={label} canUpgrade={user?.role === 'complex_admin'} />
  )
}

export function ActionButton({
  label,
  onClick,
  icon,
  busy = false,
  danger = false,
  ariaLabel,
  blocked,
}: {
  label: string
  onClick: () => void
  icon?: ReactNode
  busy?: boolean
  danger?: boolean
  ariaLabel?: string
  /** دلیلِ بسته‌بودن؛ دکمه کار نمی‌کند و نشانگر رویش همین را می‌گوید */
  blocked?: string | null
}) {
  return (
    <button
      type="button"
      aria-label={ariaLabel}
      disabled={busy}
      // نه `disabled`: دکمه‌ی خاموش در صفحه‌خوان و بعضی مرورگرها دلیلش را نمی‌گوید
      aria-disabled={blocked ? true : undefined}
      title={blocked ?? undefined}
      onClick={blocked ? undefined : onClick}
      className="flex min-h-9 items-center gap-1.5 rounded-lg border px-3 py-1.5 text-small font-semibold disabled:opacity-60 aria-disabled:cursor-not-allowed aria-disabled:opacity-55"
      style={{
        borderColor: 'var(--border-default)',
        color: danger ? 'var(--color-danger)' : 'var(--text-primary)',
      }}
    >
      {busy ? <Loader2 size={13} className="animate-spin" /> : icon}
      {label}
    </button>
  )
}

export interface Rating {
  ratingPercent: number | null
  ratingCount: number
  myScore: number | null
}

/** «امکان امتیازدهی زیر هر کارت و نمایش درصد امتیازها»؛ توضیحِ اختیاری را فقط مدیر می‌بیند */
export function RatingRow({
  value,
  name,
  canRate,
  onRate,
}: {
  value: Rating
  name: string
  canRate: boolean
  onRate: (score: number, comment: string | null) => void
}) {
  async function rate(score: number) {
    const comment = await promptText({
      title: `امتیاز ${formatNumber(score)} به «${name}»`,
      text: 'توضیح اختیاری است و فقط مدیر می‌بیند.',
      confirmLabel: 'ثبت امتیاز',
    })
    if (comment !== null) onRate(score, comment || null)
  }

  return (
    <div className="flex flex-col gap-2">
      <div className="flex items-center gap-2 text-small">
        <Award size={14} style={{ color: 'var(--color-accent-600)' }} />
        {value.ratingPercent === null ? (
          <span style={{ color: 'var(--text-tertiary)' }}>هنوز امتیازی ندارد</span>
        ) : (
          <>
            <span
              aria-hidden
              className="h-1.5 flex-1 overflow-hidden rounded-full"
              style={{ backgroundColor: 'var(--surface-sunken)' }}
            >
              <span
                className="block h-full rounded-full"
                style={{
                  width: `${value.ratingPercent}%`,
                  backgroundColor: 'var(--color-accent-500)',
                }}
              />
            </span>
            <strong style={{ color: 'var(--text-primary)' }}>
              {formatNumber(value.ratingPercent)}٪ رضایت
            </strong>
            <span style={{ color: 'var(--text-tertiary)' }}>
              (از {formatNumber(value.ratingCount)} نفر)
            </span>
          </>
        )}
      </div>
      {canRate && (
        <div
          className="flex flex-wrap items-center gap-1.5 text-small"
          style={{ color: 'var(--text-secondary)' }}
        >
          امتیاز شما:
          {[1, 2, 3, 4, 5].map((score) => {
            const mine = value.myScore === score
            return (
              <button
                key={score}
                type="button"
                aria-label={`امتیاز ${formatNumber(score)} به ${name}`}
                aria-pressed={mine}
                onClick={() => void rate(score)}
                className="h-9 w-9 rounded-lg font-bold"
                style={{
                  backgroundColor: mine ? 'var(--color-brand-500)' : 'var(--surface-sunken)',
                  color: mine ? 'white' : 'var(--text-secondary)',
                }}
              >
                {formatNumber(score)}
              </button>
            )
          })}
        </div>
      )}
    </div>
  )
}

/** ترتیبِ هفته‌ی ایرانی؛ کلید همان شماره‌ی روزِ سرور است (یکشنبه ۰) */
export const WEEKDAYS: [number, string][] = [
  [6, 'شنبه'],
  [0, 'یکشنبه'],
  [1, 'دوشنبه'],
  [2, 'سه‌شنبه'],
  [3, 'چهارشنبه'],
  [4, 'پنجشنبه'],
  [5, 'جمعه'],
]

/** چک‌باکسِ روزها درونِ یک سلکتِ بازشو */
export function WeekdaySelect({
  value,
  onChange,
  error,
}: {
  value: number[]
  onChange: (days: number[]) => void
  error?: string
}) {
  const chosen = WEEKDAYS.filter(([day]) => value.includes(day)).map(([, label]) => label)
  return (
    <div className="flex flex-col gap-1.5">
      <details className="rounded-xl border" style={{ borderColor: 'var(--border-default)' }}>
        <summary
          className="flex min-h-11 cursor-pointer items-center px-3.5 text-small font-semibold"
          style={{ color: 'var(--text-primary)' }}
        >
          {chosen.length > 0 ? chosen.join('، ') : 'روزهای هفته را انتخاب کنید'}
        </summary>
        <div className="grid grid-cols-2 gap-x-3 gap-y-1 px-3.5 pb-3">
          {WEEKDAYS.map(([day, label]) => (
            <label
              key={day}
              className="flex min-h-10 items-center gap-2 text-small"
              style={{ color: 'var(--text-secondary)' }}
            >
              <input
                type="checkbox"
                className="h-4 w-4"
                checked={value.includes(day)}
                onChange={(event) =>
                  onChange(event.target.checked ? [...value, day] : value.filter((d) => d !== day))
                }
              />
              {label}
            </label>
          ))}
        </div>
      </details>
      {error && (
        <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
          {error}
        </p>
      )}
    </div>
  )
}

export type Week = Partial<Record<number, { from: string; to: string }>>

/** روزهای هفته با ساعتِ هرکدام — ساعاتِ کاریِ مجتمع و برنامه‌ی مشاع */
export function WeekField({
  label,
  value,
  onChange,
  error,
}: {
  label: string
  value: Week
  onChange: (next: Week) => void
  error?: string
}) {
  function toggle(day: number, on: boolean) {
    const next = { ...value }
    if (on) {
      // ساعتِ روزِ قبلی را تکرار می‌کند؛ بیشترِ روزها یک ساعت دارند
      next[day] = Object.values(value).at(-1) ?? { from: '08:00', to: '20:00' }
    } else {
      delete next[day]
    }
    onChange(next)
  }

  return (
    <fieldset className="flex flex-col gap-2 text-small">
      <legend className="mb-1.5 font-semibold" style={{ color: 'var(--text-secondary)' }}>
        {label}
      </legend>
      {WEEKDAYS.map(([day, name]) => {
        const hours = value[day]
        return (
          <div
            key={day}
            className="flex min-h-12 flex-wrap items-center gap-x-3 gap-y-2 rounded-xl px-3 py-2"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-primary)' }}
          >
            <label className="flex w-28 items-center gap-2 font-semibold">
              <input
                type="checkbox"
                checked={hours !== undefined}
                onChange={(e) => toggle(day, e.target.checked)}
              />
              {name}
            </label>
            {hours ? (
              <span className="flex items-center gap-2">
                {(['from', 'to'] as const).map((edge) => (
                  <span key={edge} className="flex items-center gap-1.5">
                    {edge === 'from' ? 'از' : 'تا'}
                    <TimeField
                      bare
                      label={`${edge === 'from' ? 'شروع' : 'پایان'} ${name}`}
                      value={hours[edge]}
                      onChange={(e) =>
                        onChange({ ...value, [day]: { ...hours, [edge]: e.target.value } })
                      }
                    />
                  </span>
                ))}
              </span>
            ) : (
              <span style={{ color: 'var(--text-tertiary)' }}>تعطیل</span>
            )}
          </div>
        )
      })}
      {error && (
        <p role="alert" style={{ color: 'var(--color-danger)' }}>
          {error}
        </p>
      )}
    </fieldset>
  )
}

export interface OwnedFile {
  id: number
  kind: 'image' | 'video' | 'file'
  name: string
  size: number
  description: string | null
  isPdf: boolean
  url: string
}

const IMAGES = ['jpg', 'jpeg', 'png', 'webp', 'gif']
const VIDEOS = ['mp4', 'webm', 'mov']
const DOCUMENTS = ['pdf', 'docx', 'xlsx', 'pptx', 'doc', 'xls', 'txt', 'csv']
export const ACCEPTED_FILES = [...IMAGES, ...VIDEOS, ...DOCUMENTS]

/** همان سقف‌های `ComplexFiles::LIMITS` ِ سرور */
export function fileProblem(file: File): string | null {
  const extension = file.name.split('.').pop()?.toLowerCase() ?? ''
  const limit = IMAGES.includes(extension) ? 10 : VIDEOS.includes(extension) ? 100 : 25
  return uploadProblem(file, ACCEPTED_FILES, limit)
}

export function megabytes(size: number): string {
  return size < 1024 * 1024
    ? `${formatNumber(Math.max(1, Math.round(size / 1024)))} کیلوبایت`
    : `${formatNumber(Math.round(size / 1024 / 1024))} مگابایت`
}

/** فایل‌هایی که پس از ذخیره‌ی خودِ رکورد فرستاده می‌شوند */
export function StagedFiles({
  files,
  onChange,
  label = 'افزودن تصویر، ویدیو یا PDF',
  room = Infinity,
}: {
  files: File[]
  onChange: (next: File[]) => void
  label?: string
  /** چند فایلِ دیگر جا دارد؛ سقفِ خودِ بخش منهای فایل‌های ثبت‌شده */
  room?: number
}) {
  const [problem, setProblem] = useState<string | null>(null)

  function pick(list: FileList | null) {
    const chosen = Array.from(list ?? [])
    const good = chosen.filter((file) => fileProblem(file) === null)
    const free = Math.max(0, room - files.length)
    setProblem(
      good.length > free
        ? `بیشتر از ${formatNumber(free)} فایل دیگر جا نمی‌شود.`
        : (chosen.map(fileProblem).find(Boolean) ?? null),
    )
    onChange([...files, ...good.slice(0, free)])
  }
  const full = files.length >= room

  return (
    <div className="flex flex-col gap-2 text-small">
      <label
        className={`flex min-h-12 items-center justify-center gap-2 rounded-xl border border-dashed px-3 py-3 font-semibold ${full ? 'opacity-60' : 'cursor-pointer'}`}
        style={{ borderColor: 'var(--color-brand-500)', color: 'var(--color-brand-600)' }}
      >
        <Upload size={15} />
        {full ? 'سقف فایل‌ها پر شده است' : label}
        <input
          type="file"
          multiple
          disabled={full}
          accept={acceptFor(ACCEPTED_FILES)}
          className="sr-only"
          onChange={(e) => {
            pick(e.target.files)
            e.target.value = ''
          }}
        />
      </label>
      {files.map((file, index) => (
        <span
          key={`${file.name}-${index}`}
          className="flex items-center gap-2 rounded-lg px-3 py-2"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
        >
          <Paperclip size={13} />
          <span className="flex-1 truncate">{file.name}</span>
          <span>{megabytes(file.size)}</span>
          <button
            type="button"
            aria-label={`برداشتن ${file.name}`}
            onClick={() => onChange(files.filter((_, i) => i !== index))}
          >
            <X size={14} />
          </button>
        </span>
      ))}
      {problem && (
        <p role="alert" style={{ color: 'var(--color-danger)' }}>
          {problem}
        </p>
      )}
    </div>
  )
}

/**
 * فرستادنِ فایل‌های آماده، یکی‌یکی. رکورد پیش‌تر ذخیره شده؛ پس شکستِ یک فایل گفته می‌شود و بقیه ادامه می‌یابند، نه اینکه
 * کاربر فکر کند هیچ چیز ثبت نشده.
 */
export function useFileSender() {
  const upload = useUpload()

  async function send(
    post: (body: FormData, options: UploadOptions, file: File) => Promise<unknown>,
    files: File[],
  ) {
    for (const file of files) {
      const body = new FormData()
      body.append('file', file)
      try {
        await upload.send((options) => post(body, options, file))
      } catch (error) {
        if (!isUploadCancelled(error)) alertError(error, `«${file.name}» فرستاده نشد؛ بقیه ثبت شد.`)
      }
    }
  }

  return { send, bar: <UploadProgress upload={upload} /> }
}

type UploadOptions = { signal: AbortSignal; onUploadProgress: (fraction: number) => void }

/** پیوندِ دانلود، نه باز کردن: سرور با همین پارامتر نامِ اصلی را در سرآیند می‌گذارد، پس در گوشی و PWA هم دانلود می‌شود */
export const downloadUrl = (file: OwnedFile) => `${file.url}?download=1`

/** نمایشِ فایل‌ها: تصویرها شبکه‌ای، ویدیو پخش‌شدنی، PDF و سند با دکمه‌ی دانلود */
export function FileGallery({
  files,
  onRemove,
}: {
  files: OwnedFile[]
  onRemove?: (file: OwnedFile) => void
}) {
  if (files.length === 0) return null
  const images = files.filter((f) => f.kind === 'image')
  const videos = files.filter((f) => f.kind === 'video')
  const documents = files.filter((f) => f.kind === 'file')
  const remove = (file: OwnedFile) =>
    onRemove && (
      <button
        type="button"
        aria-label={`حذف ${file.name}`}
        onClick={() => onRemove(file)}
        className="flex h-9 w-9 items-center justify-center rounded-lg"
        style={{ backgroundColor: 'var(--surface-base)', color: 'var(--color-danger)' }}
      >
        <Trash2 size={14} />
      </button>
    )

  return (
    <div className="flex flex-col gap-3">
      {images.length > 0 && (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
          {images.map((file) => (
            <li key={file.id} className="group relative overflow-hidden rounded-2xl">
              <a href={file.url} target="_blank" rel="noopener" aria-label={`دیدن ${file.name}`}>
                <img
                  src={file.url}
                  alt={file.description ?? file.name}
                  width={480}
                  height={320}
                  loading="lazy"
                  className="aspect-[3/2] h-auto w-full object-cover transition-transform duration-500 group-hover:scale-105"
                />
              </a>
              <span className="absolute bottom-2 left-2 flex gap-1.5">
                <a
                  href={downloadUrl(file)}
                  download={file.name}
                  aria-label={`دانلود ${file.name}`}
                  className="flex h-9 w-9 items-center justify-center rounded-lg"
                  style={{ backgroundColor: 'var(--surface-base)', color: 'var(--text-primary)' }}
                >
                  <Download size={14} />
                </a>
                {remove(file)}
              </span>
            </li>
          ))}
        </ul>
      )}
      {videos.map((file) => (
        <div key={file.id} className="relative overflow-hidden rounded-2xl">
          {/* ویدیوی کاربر زیرنویس ندارد؛ همان کمبودِ ثبت‌شده‌ی پیام‌رسان (۱۰/۱۲) */}
          {/* eslint-disable-next-line jsx-a11y/media-has-caption */}
          <video
            src={file.url}
            controls
            preload="metadata"
            aria-label={file.name}
            className="aspect-video w-full bg-black"
          />
          <span className="absolute left-2 top-2 flex gap-1.5">
            <a
              href={downloadUrl(file)}
              download={file.name}
              aria-label={`دانلود ${file.name}`}
              className="flex h-9 w-9 items-center justify-center rounded-lg"
              style={{ backgroundColor: 'var(--surface-base)', color: 'var(--text-primary)' }}
            >
              <Download size={14} />
            </a>
            {remove(file)}
          </span>
        </div>
      ))}
      {documents.map((file) => (
        <div
          key={file.id}
          className="flex items-center gap-3 rounded-xl px-3.5 py-3 text-small"
          style={{ backgroundColor: 'var(--surface-sunken)' }}
        >
          <span
            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-white"
            style={{
              backgroundColor: file.isPdf ? 'var(--color-danger)' : 'var(--color-brand-500)',
            }}
          >
            <FileText size={17} />
          </span>
          <span className="min-w-0 flex-1">
            <strong className="block truncate" style={{ color: 'var(--text-primary)' }}>
              {file.description || file.name}
            </strong>
            <span style={{ color: 'var(--text-tertiary)' }}>
              {file.isPdf ? 'PDF' : 'سند'} · {megabytes(file.size)}
            </span>
          </span>
          <a
            href={downloadUrl(file)}
            download={file.name}
            className="flex min-h-9 items-center gap-1.5 rounded-lg px-3 py-1.5 font-bold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            <Download size={14} />
            دانلود
          </a>
          {remove(file)}
        </div>
      ))}
    </div>
  )
}

/** حذفِ یک فایل با پرسش؛ خودِ بخش می‌گوید کدام کلید کهنه شود */
export function useFileRemoval(invalidate: readonly (readonly unknown[])[]) {
  const { run } = useApiAction()
  return (file: OwnedFile, remove: () => ReturnType<typeof api>) =>
    void run(remove, {
      confirm: { title: `«${file.name}» حذف شود؟`, confirmLabel: 'حذف کن', danger: true },
      success: 'فایل حذف شد.',
      errorFallback: 'حذف فایل ممکن نشد.',
      invalidate: [...invalidate],
    })
}
