import { useState, type ReactNode } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import {
  ArrowLeft,
  ArrowRight,
  ChevronLeft,
  Download,
  FileText,
  Pencil,
  Plus,
  Trash2,
  Upload,
  X,
} from 'lucide-react'
import { Card } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useApiAction } from '@/shared/hooks/useAction'
import { promptText } from '@/shared/lib/alert'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { acceptFor } from '@/shared/lib/upload'
import {
  ACCEPTED_FILES,
  ActionButton,
  fileProblem,
  megabytes,
  useFileSender,
  type OwnedFile,
} from '../communityParts'
import { useShelfTrail } from './useShelfTrail'

interface Folder {
  id: number
  name: string
  items: number
}

interface ShelfFile extends OwnedFile {
  addedAt: string | null
}

interface Shelf {
  path: { id: number; name: string }[]
  folders: Folder[]
  files: ShelfFile[]
}

/**
 * پوشه‌های قرارداد (۱۶/۱۱): «مثلِ پوشه‌ی کامپیوتر» — پوشه در پوشه، و در هرکدام فایل با توضیح. پوشه‌ی باز در نشانیِ صفحه است و
 * دکمه‌ی بازگشتِ گوشی و مرورگر یک پوشه بالا می‌رود (`useShelfTrail`). مجوزِ هر قفسه را سرور در هر درخواست می‌سنجد.
 */
export function ShelfBrowser({ shelf, title }: { shelf: string; title: string }) {
  const [params] = useSearchParams()
  const folder = params.get('folder') ?? ''
  const { data, error, isLoading, refetch } = useQuery({
    queryKey: queryKeys.contracts.shelf(shelf, folder),
    queryFn: ({ signal }) =>
      api<Shelf>(`/contracts/shelves/${shelf}?folder=${encodeURIComponent(folder)}`, { signal }),
  })
  const trail = useShelfTrail(folder, data?.path)

  return (
    <Card
      title={title}
      actions={<NewFolder shelf={shelf} parent={folder ? Number(folder) : null} />}
    >
      <div className="flex flex-col gap-5">
        <div
          className="flex items-center gap-2 rounded-xl px-2 py-2 text-small"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
        >
          <div className="flex shrink-0 gap-1">
            <StepButton
              label="بازگشت به پوشه‌ی قبلی"
              icon={<ArrowRight size={16} />}
              disabled={!trail.canGoBack}
              onClick={() => trail.up(1)}
            />
            <StepButton
              label="رفتن به پوشه‌ی بعدی"
              icon={<ArrowLeft size={16} />}
              disabled={!trail.canGoForward}
              onClick={trail.forward}
            />
          </div>
          <nav aria-label="مسیر پوشه" className="flex min-w-0 flex-1 flex-wrap items-center gap-1">
            <Crumb
              label="همه‌ی پوشه‌ها"
              current={!folder}
              onClick={() => trail.up(data?.path.length ?? 0)}
            />
            {data?.path.map((step, index) => (
              <span key={step.id} className="flex min-w-0 items-center gap-1">
                <ChevronLeft size={13} className="shrink-0" aria-hidden />
                <Crumb
                  label={step.name}
                  current={index === data.path.length - 1}
                  onClick={() => trail.up(data.path.length - 1 - index)}
                />
              </span>
            ))}
          </nav>
        </div>

        {isLoading && <CardListSkeleton items={2} />}
        {error && <ErrorState error={error} onRetry={() => void refetch()} />}
        {data && (
          <>
            <Uploader key={folder} shelf={shelf} folder={folder} />
            {data.folders.length > 0 && (
              <ul
                aria-label="پوشه‌ها"
                className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4"
              >
                {data.folders.map((row) => (
                  <FolderTile
                    key={row.id}
                    shelf={shelf}
                    folder={row}
                    onOpen={() => trail.open(row.id)}
                  />
                ))}
              </ul>
            )}
            {data.files.length > 0 && (
              <ul aria-label="فایل‌ها" className="grid gap-3 lg:grid-cols-2">
                {data.files.map((file) => (
                  <FileRow key={file.id} shelf={shelf} file={file} />
                ))}
              </ul>
            )}
            {data.folders.length + data.files.length === 0 && (
              <EmptyState
                message={folder ? 'این پوشه خالی است.' : 'هنوز پوشه یا فایلی نیست.'}
                hint="پوشه بسازید یا فایل اضافه کنید."
              />
            )}
          </>
        )}
      </div>
    </Card>
  )
}

/** آیکون‌های بازگشت و جلو؛ در راست‌به‌چپ «بازگشت» رو به راست است */
function StepButton({
  label,
  icon,
  disabled,
  onClick,
}: {
  label: string
  icon: ReactNode
  disabled: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      disabled={disabled}
      onClick={onClick}
      className="flex h-9 w-9 items-center justify-center rounded-lg border transition-colors hover:border-[var(--color-brand-500)] disabled:pointer-events-none disabled:opacity-40"
      style={{
        borderColor: 'var(--border-default)',
        backgroundColor: 'var(--surface-base)',
        color: 'var(--text-primary)',
      }}
    >
      {icon}
    </button>
  )
}

function Crumb({
  label,
  current,
  onClick,
}: {
  label: string
  current: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      aria-current={current ? 'page' : undefined}
      onClick={onClick}
      className="max-w-48 truncate rounded-lg px-2 py-1 font-semibold"
      style={{ color: current ? 'var(--text-primary)' : 'var(--color-brand-600)' }}
    >
      {label}
    </button>
  )
}

function NewFolder({ shelf, parent }: { shelf: string; parent: number | null }) {
  const { call, isBusy } = useApiAction()

  async function create() {
    const name = await promptText({
      title: 'پوشه‌ی جدید',
      placeholder: 'نام پوشه',
      confirmLabel: 'ساختن',
      required: true,
    })
    if (name === null) return
    await call(
      `/contracts/shelves/${shelf}/folders`,
      { method: 'POST', body: { name, parent_id: parent } },
      {
        success: 'پوشه ساخته شد.',
        errorFallback: 'ساختن پوشه ممکن نشد.',
        invalidate: [queryKeys.contracts.all()],
      },
    )
  }

  return (
    <ActionButton
      label="پوشه‌ی جدید"
      icon={<Plus size={14} />}
      busy={isBusy}
      onClick={() => void create()}
    />
  )
}

function FolderTile({
  shelf,
  folder,
  onOpen,
}: {
  shelf: string
  folder: Folder
  onOpen: () => void
}) {
  const { call, isBusy } = useApiAction()
  const invalidate = [queryKeys.contracts.all()]

  async function rename() {
    const name = await promptText({
      title: 'نام جدید پوشه',
      defaultValue: folder.name,
      confirmLabel: 'ذخیره',
      required: true,
    })
    if (name === null || name === folder.name) return
    await call(
      `/contracts/shelves/${shelf}/folders/${folder.id}`,
      { method: 'PUT', body: { name } },
      { success: 'نام پوشه عوض شد.', invalidate },
    )
  }

  function remove() {
    void call(
      `/contracts/shelves/${shelf}/folders/${folder.id}`,
      { method: 'DELETE' },
      {
        confirm: {
          title: `پوشه‌ی «${folder.name}» حذف شود؟`,
          text:
            folder.items > 0
              ? `هر چه درونش هست (${formatNumber(folder.items)} مورد و زیرپوشه‌ها) هم حذف می‌شود.`
              : 'این پوشه خالی است.',
          confirmLabel: 'حذف کن',
          danger: true,
        },
        success: 'پوشه حذف شد.',
        invalidate,
      },
    )
  }

  return (
    <li
      className="group flex flex-col rounded-2xl border card-lift hover:border-[var(--color-accent-500)]"
      style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
    >
      <button
        type="button"
        aria-label={`بازکردن پوشه‌ی ${folder.name}`}
        onClick={onOpen}
        className="flex flex-1 flex-col items-center gap-2 px-3 pt-4 text-center"
      >
        <svg
          aria-hidden
          viewBox="0 0 48 40"
          className="h-16 w-20 transition-transform duration-300 group-hover:scale-105"
        >
          <path
            d="M3 8a4 4 0 0 1 4-4h11l5 5h18a4 4 0 0 1 4 4v18a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4z"
            fill="var(--color-accent-600)"
          />
          {folder.items > 0 && (
            <rect x="8" y="11" width="32" height="14" rx="1.5" fill="var(--surface-base)" />
          )}
          <path
            d="M3 18a3 3 0 0 1 3-3h36a3 3 0 0 1 3 3v14a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4z"
            fill="var(--color-accent-500)"
          />
        </svg>
        <strong
          className="line-clamp-2 w-full break-words text-small leading-6"
          style={{ color: 'var(--text-primary)' }}
        >
          {folder.name}
        </strong>
        <span className="text-tiny" style={{ color: 'var(--text-tertiary)' }}>
          {folder.items > 0 ? `${formatNumber(folder.items)} مورد` : 'خالی'}
        </span>
      </button>
      <span className="flex justify-center gap-1 p-2">
        <IconButton
          label={`تغییر نام ${folder.name}`}
          busy={isBusy}
          onClick={() => void rename()}
          icon={<Pencil size={14} />}
        />
        <IconButton
          label={`حذف پوشه‌ی ${folder.name}`}
          busy={isBusy}
          danger
          onClick={remove}
          icon={<Trash2 size={14} />}
        />
      </span>
    </li>
  )
}

function IconButton({
  label,
  icon,
  onClick,
  busy,
  danger = false,
}: {
  label: string
  icon: ReactNode
  onClick: () => void
  busy: boolean
  danger?: boolean
}) {
  return (
    <button
      type="button"
      aria-label={label}
      disabled={busy}
      onClick={onClick}
      className="flex h-9 w-9 items-center justify-center rounded-lg disabled:opacity-60"
      style={{
        backgroundColor: 'var(--surface-sunken)',
        color: danger ? 'var(--color-danger)' : 'var(--text-secondary)',
      }}
    >
      {icon}
    </button>
  )
}

function FileRow({ shelf, file }: { shelf: string; file: ShelfFile }) {
  const { call, isBusy } = useApiAction()
  const invalidate = [queryKeys.contracts.all()]

  async function describe() {
    const description = await promptText({
      title: 'توضیح فایل',
      text: file.name,
      defaultValue: file.description ?? '',
      confirmLabel: 'ذخیره',
    })
    if (description === null) return
    await call(
      `/contracts/shelves/${shelf}/files/${file.id}`,
      { method: 'PUT', body: { description: description || null } },
      { success: 'توضیح ذخیره شد.', invalidate },
    )
  }

  return (
    <li
      className="flex items-start gap-3 rounded-2xl p-3 text-small"
      style={{ backgroundColor: 'var(--surface-sunken)' }}
    >
      <a
        href={file.url}
        target="_blank"
        rel="noopener"
        aria-label={`دیدن ${file.name}`}
        className="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-xl text-white"
        style={{ backgroundColor: file.isPdf ? 'var(--color-danger)' : 'var(--color-brand-500)' }}
      >
        {file.kind === 'image' ? (
          <img
            src={file.url}
            alt=""
            width={112}
            height={112}
            loading="lazy"
            className="h-full w-full object-cover"
          />
        ) : (
          <FileText size={22} />
        )}
      </a>
      <span className="min-w-0 flex-1 leading-6">
        <strong className="block truncate" style={{ color: 'var(--text-primary)' }}>
          {file.name}
        </strong>
        {file.description && (
          <span className="block break-words" style={{ color: 'var(--text-secondary)' }}>
            {file.description}
          </span>
        )}
        <span className="block text-tiny" style={{ color: 'var(--text-tertiary)' }}>
          {[megabytes(file.size), file.addedAt].filter(Boolean).join(' · ')}
        </span>
      </span>
      <span className="flex shrink-0 flex-wrap justify-end gap-1">
        <a
          href={file.url}
          download={file.name}
          aria-label={`دانلود ${file.name}`}
          className="flex h-9 w-9 items-center justify-center rounded-lg"
          style={{ color: 'var(--text-secondary)' }}
        >
          <Download size={14} />
        </a>
        <IconButton
          label={`توضیح ${file.name}`}
          busy={isBusy}
          onClick={() => void describe()}
          icon={<Pencil size={14} />}
        />
        <IconButton
          label={`حذف ${file.name}`}
          busy={isBusy}
          danger
          icon={<Trash2 size={14} />}
          onClick={() =>
            void call(
              `/contracts/shelves/${shelf}/files/${file.id}`,
              { method: 'DELETE' },
              {
                confirm: {
                  title: `«${file.name}» حذف شود؟`,
                  confirmLabel: 'حذف کن',
                  danger: true,
                },
                success: 'فایل حذف شد.',
                invalidate,
              },
            )
          }
        />
      </span>
    </li>
  )
}

interface Staged {
  key: string
  file: File
  description: string
}

/** چند فایل با هم، هرکدام با توضیحِ خودش: «برای هر فایل باید توضیحات هم بگذارد» */
function Uploader({ shelf, folder }: { shelf: string; folder: string }) {
  const [staged, setStaged] = useState<Staged[]>([])
  const [problem, setProblem] = useState<string | null>(null)
  const { run, isBusy } = useApiAction()
  const sender = useFileSender()

  function pick(list: FileList | null) {
    const chosen = Array.from(list ?? [])
    setProblem(chosen.map(fileProblem).find(Boolean) ?? null)
    const good = chosen.filter((file) => fileProblem(file) === null)
    setStaged((rows) => [
      ...rows,
      ...good.map((file, i) => ({
        key: `${file.name}-${file.lastModified}-${rows.length + i}`,
        file,
        description: '',
      })),
    ])
  }

  const upload = () =>
    void run(
      () =>
        sender.send(
          (form, options, file) => {
            const row = staged.find((s) => s.file === file)
            if (row?.description.trim()) form.append('description', row.description.trim())
            if (folder) form.append('folder_id', folder)
            return api(`/contracts/shelves/${shelf}/files`, {
              method: 'POST',
              body: form,
              ...options,
            })
          },
          staged.map((row) => row.file),
        ),
      { invalidate: [queryKeys.contracts.all()], onDone: () => setStaged([]) },
    )

  return (
    <div className="flex flex-col gap-2 text-small">
      <label
        className="flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed px-3 py-3 font-semibold"
        style={{ borderColor: 'var(--color-brand-500)', color: 'var(--color-brand-600)' }}
      >
        <Upload size={15} />
        افزودن فایل (تصویر، PDF، Word، Excel…)
        <input
          type="file"
          multiple
          accept={acceptFor(ACCEPTED_FILES)}
          className="sr-only"
          onChange={(e) => {
            pick(e.target.files)
            e.target.value = ''
          }}
        />
      </label>
      {staged.map((row) => (
        <div
          key={row.key}
          className="flex flex-wrap items-center gap-2 rounded-xl px-3 py-2"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
        >
          <span className="min-w-0 flex-1 basis-40 truncate font-semibold">{row.file.name}</span>
          <input
            type="text"
            maxLength={255}
            aria-label={`توضیح ${row.file.name}`}
            placeholder="توضیح این فایل"
            value={row.description}
            onChange={(e) =>
              setStaged((rows) =>
                rows.map((r) => (r.key === row.key ? { ...r, description: e.target.value } : r)),
              )
            }
            className="field min-w-0 flex-1 basis-56 rounded-lg px-3 py-2"
          />
          <button
            type="button"
            aria-label={`برداشتن ${row.file.name}`}
            disabled={isBusy}
            onClick={() => setStaged((rows) => rows.filter((r) => r.key !== row.key))}
            className="flex h-9 w-9 items-center justify-center"
          >
            <X size={14} />
          </button>
        </div>
      ))}
      {problem && (
        <p role="alert" style={{ color: 'var(--color-danger)' }}>
          {problem}
        </p>
      )}
      {sender.bar}
      {staged.length > 0 && (
        <button
          type="button"
          disabled={isBusy}
          onClick={upload}
          className="self-start rounded-xl px-5 py-2.5 font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          بارگذاری {formatNumber(staged.length)} فایل
        </button>
      )}
    </div>
  )
}
