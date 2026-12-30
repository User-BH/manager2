import { useState } from 'react'
import { Paperclip } from 'lucide-react'
import { DocumentPicker } from '@/shared/ui/DocumentPicker'
import { Modal } from '@/shared/ui/Modal'
import { useApiAction } from '@/shared/hooks/useAction'
import { api } from '@/shared/lib/api'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import {
  ACCEPTED_FILES,
  ActionButton,
  FileGallery,
  fileProblem,
  useFileRemoval,
  useFileSender,
  type OwnedFile,
} from '../communityParts'

/** همان `AdSpaceDesk::FILES` */
export const AD_FILES = 5

/** جای بارگذاریِ فضا و قرارداد: کشیدن و رهاکردن، پیش‌نمایش و سقفِ پنج فایل («جزئیات ۶»، بندِ ۱) */
export function AdFilePicker({
  title,
  files,
  onChange,
  taken = 0,
}: {
  title: string
  files: File[]
  onChange: (next: File[]) => void
  /** فایل‌هایی که از قبل ثبت شده‌اند */
  taken?: number
}) {
  return (
    <DocumentPicker
      label={title}
      title={title}
      files={files}
      onChange={onChange}
      taken={taken}
      max={AD_FILES}
      extensions={ACCEPTED_FILES}
      check={fileProblem}
      kinds="بکشید و این‌جا رها کنید یا بزنید و انتخاب کنید؛ عکس تا ۱۰، ویدیو تا ۱۰۰ و PDF یا سند تا ۲۵ مگابایت"
    />
  )
}

export const useAdFileRemoval = () => {
  const remove = useFileRemoval([queryKeys.adSpaces.all()])
  return (file: OwnedFile) =>
    remove(file, () => api(`/ad-spaces/files/${file.id}`, { method: 'DELETE' }))
}

/** فایل‌های یک قرارداد: خودِ فایل‌ها روی کارت، و افزودن در پنجره‌ی جدا تا کارت‌ها کوتاه بمانند */
export function ContractFiles({
  contract,
  readOnly = false,
}: {
  contract: { id: number; brand: string; files?: OwnedFile[] }
  readOnly?: boolean
}) {
  const files = contract.files ?? []
  const [open, setOpen] = useState(false)
  const [staged, setStaged] = useState<File[]>([])
  const { run, isBusy } = useApiAction()
  const sender = useFileSender()
  const removeFile = useAdFileRemoval()
  const full = files.length >= AD_FILES
  const close = () => {
    setStaged([])
    setOpen(false)
  }

  if (readOnly) return <FileGallery files={files} />
  return (
    <div className="flex flex-col gap-3">
      <FileGallery files={files} onRemove={removeFile} />
      <span className="self-start">
        <ActionButton
          label={`افزودن فایل (${formatNumber(files.length)} از ${formatNumber(AD_FILES)})`}
          ariaLabel={`افزودن فایل به قرارداد ${contract.brand}`}
          icon={<Paperclip size={13} />}
          blocked={full ? 'هر قرارداد حداکثر ۵ فایل دارد؛ برای فایل تازه یکی را حذف کنید.' : null}
          onClick={() => setOpen(true)}
        />
      </span>
      {open && (
        <Modal open title={`فایل‌های قرارداد ${contract.brand}`} onClose={close}>
          <div className="flex flex-col gap-4">
            <AdFilePicker
              title="فایل‌ها و تصاویر قرارداد"
              files={staged}
              onChange={setStaged}
              taken={files.length}
            />
            {sender.bar}
            <button
              type="button"
              disabled={isBusy || staged.length === 0}
              onClick={() =>
                void run(
                  () =>
                    sender.send(
                      (body, options) =>
                        api(`/ad-spaces/bookings/${contract.id}/files`, {
                          method: 'POST',
                          body,
                          ...options,
                        }),
                      staged,
                    ),
                  { invalidate: [queryKeys.adSpaces.all()], onDone: close },
                )
              }
              className="rounded-xl py-3 text-body font-bold text-white disabled:opacity-60"
              style={{ backgroundColor: 'var(--color-brand-500)' }}
            >
              بارگذاری
            </button>
          </div>
        </Modal>
      )}
    </div>
  )
}
