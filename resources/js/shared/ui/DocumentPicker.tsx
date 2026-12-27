import { useEffect, useMemo, useState } from 'react'
import { FileSpreadsheet, FileText, ImageIcon, Presentation, UploadCloud, X } from 'lucide-react'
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
}) {
  const [problem, setProblem] = useState<string | null>(null)
  const [dragging, setDragging] = useState(false)
  const room = Math.max(0, MAX_DOCUMENTS - taken - files.length)
  const message = problem ?? error

  function add(list: FileList | null) {
    const chosen = Array.from(list ?? [])
    const good = chosen.filter((file) => uploadProblem(file, extensions) === null)
    const bad = chosen.find((file) => !good.includes(file))
    setProblem(
      bad
        ? `«${bad.name}»: ${uploadProblem(bad, extensions)}`
        : good.length > room
          ? `حداکثر ${formatNumber(MAX_DOCUMENTS)} فایل می‌توانید بفرستید.`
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
        className={`flex flex-col items-center gap-2 rounded-2xl border-2 border-dashed px-4 py-6 text-center transition-colors focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-[var(--color-brand-500)] ${room === 0 ? 'opacity-60' : 'cursor-pointer'}`}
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
          عکس، PDF، ورد، اکسل یا پاورپوینت
          <br />
          تا {formatNumber(MAX_DOCUMENTS)} فایل، هر کدام حداکثر {formatNumber(MAX_UPLOAD_MB)}{' '}
          مگابایت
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

/** پیش‌نمایشِ کوچکِ عکس، یا نشانِ نوعِ فایل */
function Thumbnail({ file }: { file: File }) {
  const image = file.type.startsWith('image/')
  const url = useMemo(() => (image ? URL.createObjectURL(file) : null), [file, image])
  useEffect(() => () => void (url && URL.revokeObjectURL(url)), [url])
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
