import { useEffect, useMemo, useState, type DragEvent } from 'react'
import {
  Camera,
  FileSpreadsheet,
  FileText,
  ImageIcon,
  ImagePlus,
  Presentation,
  Undo2,
  UploadCloud,
  X,
} from 'lucide-react'
import { formatNumber } from '@/shared/lib/format'
import {
  DOCUMENT_EXTENSIONS,
  MAX_DOCUMENTS,
  MAX_UPLOAD_MB,
  acceptFor,
  uploadProblem,
} from '@/shared/lib/upload'

const ICONS: Record<string, typeof FileText> = {
  xls: FileSpreadsheet,
  xlsx: FileSpreadsheet,
  ppt: Presentation,
  pptx: Presentation,
}

const extensionOf = (name: string) => name.split('.').pop()?.toLowerCase() ?? ''

/**
 * چند فایل برای یک فرم: رسیدِ واریز و فایلِ قبض («جزئیات ۲»، بندهای ۱۴ و ۱۶) و تیکتِ پشتیبانی («جزئیات ۳»، بندِ ۵). کشیدن و رهاکردن یا انتخاب؛ نوع، حجم و شمار
 * پیش از فرستادن گفته می‌شود.
 */
export function DocumentPicker({
  label,
  title,
  files,
  onChange,
  taken = 0,
  error,
  extensions = DOCUMENT_EXTENSIONS,
  max = MAX_DOCUMENTS,
  check = (file) => uploadProblem(file, extensions),
  kinds = `عکس، PDF، ورد، اکسل یا پاورپوینت؛ هر کدام حداکثر ${formatNumber(MAX_UPLOAD_MB)} مگابایت`,
}: {
  /** نامِ فیلد برای صفحه‌خوان */
  label: string
  title: string
  files: File[]
  onChange: (next: File[]) => void
  /** شمارِ فایل‌هایی که پیش‌تر ثبت شده‌اند */
  taken?: number
  error?: string | null
  extensions?: readonly string[]
  /** سقفِ شمارِ فایل‌ها */
  max?: number
  /** مشکلِ یک فایل، اگر قاعده‌اش جز سندِ معمولی است */
  check?: (file: File) => string | null
  /** نوع و حجمِ پذیرفته، برای خواندن */
  kinds?: string
}) {
  const [problem, setProblem] = useState<string | null>(null)
  const [dragging, setDragging] = useState(false)
  const room = Math.max(0, max - taken - files.length)
  const message = problem ?? error

  function add(list: FileList | null) {
    const chosen = Array.from(list ?? [])
    const good = chosen.filter((file) => check(file) === null)
    const bad = chosen.find((file) => !good.includes(file))
    setProblem(
      bad
        ? `«${bad.name}»: ${check(bad)}`
        : good.length > room
          ? `حداکثر ${formatNumber(max)} فایل می‌توانید بفرستید.`
          : null,
    )
    if (good.length > 0) onChange([...files, ...good.slice(0, room)])
  }

  return (
    <div className="flex flex-col gap-3">
      <label
        onDragOver={(event) => {
          event.preventDefault()
          setDragging(true)
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={(event) => {
          event.preventDefault()
          setDragging(false)
          add(event.dataTransfer.files)
        }}
        className={`relative flex flex-col items-center gap-2 rounded-2xl border-2 border-dashed px-4 py-6 text-center transition-colors focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-[var(--color-brand-500)] ${room === 0 ? 'opacity-60' : 'cursor-pointer'}`}
        style={{
          borderColor: dragging ? 'var(--color-brand-500)' : 'var(--border-default)',
          backgroundColor: `color-mix(in srgb, var(--color-brand-500) ${dragging ? 14 : 5}%, transparent)`,
        }}
      >
        <span
          className="flex h-12 w-12 items-center justify-center rounded-2xl text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          <UploadCloud size={26} aria-hidden />
        </span>
        <span className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
          {room === 0 ? 'سقف فایل‌ها پر شده است' : title}
        </span>
        <span className="text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
          {kinds}
        </span>
        <span
          className="flex items-center gap-2 text-tiny"
          style={{ color: 'var(--text-tertiary)' }}
        >
          <span aria-hidden className="flex gap-1">
            {Array.from({ length: max }, (_, index) => index + 1).map((slot) => (
              <span
                key={slot}
                className="h-1.5 w-6 rounded-full"
                style={{
                  backgroundColor:
                    slot <= max - room ? 'var(--color-brand-500)' : 'var(--border-default)',
                }}
              />
            ))}
          </span>
          {formatNumber(max - room)} از {formatNumber(max)} فایل
        </span>
        <input
          type="file"
          multiple
          disabled={room === 0}
          aria-label={label}
          accept={acceptFor(extensions)}
          className="sr-only"
          onChange={(event) => {
            add(event.target.files)
            event.target.value = ''
          }}
        />
      </label>

      {files.length > 0 && (
        <ul className="grid gap-2 sm:grid-cols-2" aria-label="فایل‌های انتخاب‌شده">
          {files.map((file, index) => (
            <li
              key={`${file.name}-${file.size}-${index}`}
              className="flex min-w-0 items-center gap-3 rounded-xl border p-2.5"
              style={{
                borderColor: 'var(--border-subtle)',
                backgroundColor: 'var(--surface-sunken)',
              }}
            >
              <Thumbnail file={file} />
              <span className="min-w-0 flex-1">
                <bdi
                  className="block truncate text-small font-semibold"
                  style={{ color: 'var(--text-primary)' }}
                >
                  {file.name}
                </bdi>
                <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  {formatNumber(Math.max(1, Math.round(file.size / 1024)))} کیلوبایت
                </span>
              </span>
              <button
                type="button"
                aria-label={`برداشتن ${file.name}`}
                onClick={() => {
                  setProblem(null)
                  onChange(files.filter((_, i) => i !== index))
                }}
                className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"
                style={{ color: 'var(--color-danger)' }}
              >
                <X size={16} />
              </button>
            </li>
          ))}
        </ul>
      )}

      {message && (
        <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
          {message}
        </p>
      )}
    </div>
  )
}

/** نشانیِ پیش‌نمایشِ عکسی که هنوز فرستاده نشده */
function usePreview(file: File | null): string | null {
  const image = file?.type.startsWith('image/') ? file : null
  const url = useMemo(() => (image ? URL.createObjectURL(image) : null), [image])
  useEffect(() => () => void (url && URL.revokeObjectURL(url)), [url])
  return url
}

const IMAGES = ['jpg', 'jpeg', 'png', 'webp'] as const

/**
 * یک تصویر با پیش‌نمایشِ زنده («جزئیات ۴»، بندِ ۷): تا تصویری نیست کادرِ کشیدن و رهاکردن؛ وقتی هست خودِ عکس با دکمه‌ی «عوض کردن
 * تصویر». عکسِ تازه همان لحظه جای قبلی می‌نشیند.
 */
export function PhotoPicker({
  label,
  file,
  current,
  onChange,
}: {
  label: string
  file: File | null
  /** نشانیِ تصویرِ ثبت‌شده */
  current: string | null
  onChange: (file: File | null) => void
}) {
  const [problem, setProblem] = useState<string | null>(null)
  const [dragging, setDragging] = useState(false)
  const shown = usePreview(file) ?? current

  function pick(next: File | undefined) {
    if (!next) return
    const issue = uploadProblem(next, IMAGES)
    setProblem(issue)
    if (!issue) onChange(next)
  }
  const drop = {
    onDragOver: (event: DragEvent) => {
      event.preventDefault()
      setDragging(true)
    },
    onDragLeave: () => setDragging(false),
    onDrop: (event: DragEvent) => {
      event.preventDefault()
      setDragging(false)
      pick(event.dataTransfer.files[0])
    },
  }
  const input = (
    <input
      type="file"
      aria-label={shown ? `عوض کردن ${label}` : label}
      accept={acceptFor(IMAGES)}
      className="sr-only"
      onChange={(event) => {
        pick(event.target.files?.[0])
        event.target.value = ''
      }}
    />
  )
  const focus =
    'focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-[var(--color-brand-500)]'

  return (
    <div className="flex flex-col gap-2">
      <div
        {...drop}
        className={`rounded-2xl border-2 p-4 transition-colors ${shown ? '' : 'border-dashed'}`}
        style={{
          borderColor: dragging ? 'var(--color-brand-500)' : 'var(--border-default)',
          backgroundColor: `color-mix(in srgb, var(--color-brand-500) ${dragging ? 14 : 5}%, transparent)`,
        }}
      >
        {shown ? (
          <div className="flex flex-wrap items-center gap-4">
            <img
              src={shown}
              alt={label}
              loading="lazy"
              width={112}
              height={112}
              className="h-28 w-28 shrink-0 rounded-2xl object-cover shadow-md"
            />
            <div className="flex min-w-0 flex-1 flex-col items-start gap-2">
              <span className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
                {label}
              </span>
              <span className="text-small" style={{ color: 'var(--text-tertiary)' }}>
                {file ? 'تصویر تازه؛ با «ذخیره» ثبت می‌شود.' : 'همین تصویر روی کارت دیده می‌شود.'}
              </span>
              <span className="flex flex-wrap gap-2">
                <label
                  className={`relative flex min-h-10 cursor-pointer items-center gap-2 rounded-xl px-4 text-small font-bold text-white shadow-sm ${focus}`}
                  style={{
                    background:
                      'linear-gradient(135deg, var(--color-brand-500), var(--color-brand-700))',
                  }}
                >
                  <Camera size={16} />
                  عوض کردن تصویر
                  {input}
                </label>
                {file && (
                  <button
                    type="button"
                    onClick={() => onChange(null)}
                    className="flex min-h-10 items-center gap-1.5 rounded-xl border px-3 text-small font-semibold"
                    style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
                  >
                    {current ? <Undo2 size={15} /> : <X size={15} />}
                    {current ? 'همان تصویر قبلی' : 'برداشتن تصویر'}
                  </button>
                )}
              </span>
            </div>
          </div>
        ) : (
          <label className={`relative flex cursor-pointer items-center gap-4 rounded-xl ${focus}`}>
            <span
              className="flex h-20 w-20 shrink-0 items-center justify-center rounded-2xl text-white shadow-md"
              style={{
                background:
                  'linear-gradient(135deg, var(--color-brand-500), var(--color-brand-700))',
              }}
            >
              <ImagePlus size={32} aria-hidden />
            </span>
            <span className="flex flex-col gap-1">
              <span className="text-body font-bold" style={{ color: 'var(--text-primary)' }}>
                {label}
              </span>
              <span className="text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
                اینجا بزنید یا عکس را بکشید و رها کنید؛ JPG، PNG یا WebP تا{' '}
                {formatNumber(MAX_UPLOAD_MB)} مگابایت
              </span>
            </span>
            {input}
          </label>
        )}
      </div>
      {problem && (
        <p role="alert" className="text-small" style={{ color: 'var(--color-danger)' }}>
          {problem}
        </p>
      )}
    </div>
  )
}

/** پیش‌نمایشِ کوچکِ عکس، یا نشانِ نوعِ فایل */
function Thumbnail({ file }: { file: File }) {
  const image = file.type.startsWith('image/')
  const url = usePreview(file)
  const Icon = ICONS[extensionOf(file.name)] ?? (image ? ImageIcon : FileText)

  return (
    <span
      className="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg"
      style={{ backgroundColor: 'var(--surface-base)', color: 'var(--color-brand-600)' }}
    >
      {url ? (
        <img
          src={url}
          alt=""
          loading="lazy"
          width={44}
          height={44}
          className="h-full w-full object-cover"
        />
      ) : (
        <Icon size={20} aria-hidden />
      )}
    </span>
  )
}
