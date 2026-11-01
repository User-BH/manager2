import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2, Paperclip, X } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { SelectField, TextField } from '@/shared/ui/Field'
import { api } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { TICKET_IMAGE_EXTENSIONS, acceptFor, uploadProblem } from '@/shared/lib/upload'
import { isUploadCancelled, useUpload } from '@/shared/hooks/useUpload'
import { UploadProgress } from '@/shared/ui/UploadProgress'
import type { Option, TicketSummary } from './ticketTypes'

const schema = z.object({
  title: z
    .string()
    .trim()
    .min(3, 'عنوان را کامل‌تر بنویسید')
    .max(150, 'عنوان بیش از حد طولانی است'),
  topic: z.string().min(1, 'موضوع را انتخاب کنید'),
  body: z
    .string()
    .trim()
    .min(10, 'درخواست را کامل‌تر بنویسید')
    .max(5000, 'متن بیش از حد طولانی است'),
})

type Values = z.infer<typeof schema>

/**
 * ثبتِ تیکتِ تازه (۱۴/۴؛ سندِ اولیه ۱۱.۱): عنوان، موضوع، متن و یک تصویرِ اختیاری، با پیشرفتِ ارسال و خطای هر فیلد.
 * دکمه هنگامِ ارسال غیرفعال است؛ سرور هم دو ارسالِ یکسانِ پشتِ هم را یک تیکت می‌کند.
 */
export function NewTicketModal({
  topics,
  onClose,
  onCreated,
}: {
  topics: Option[]
  onClose: () => void
  onCreated: (ticket: TicketSummary, message: string) => void
}) {
  const upload = useUpload()
  const [file, setFile] = useState<File | null>(null)
  const [fileError, setFileError] = useState<string | null>(null)
  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { title: '', topic: '', body: '' },
  })

  async function onSubmit(values: Values) {
    const form = new FormData()
    Object.entries(values).forEach(([key, value]) => form.append(key, value))
    if (file) form.append('attachment', file)
    try {
      const res = await upload.send((options) =>
        api<{ message: string; ticket: TicketSummary }>('/support/tickets', {
          method: 'POST',
          body: form,
          ...options,
        }),
      )
      onCreated(res.ticket, res.message)
    } catch (error) {
      if (isUploadCancelled(error)) return
      alertError(error, 'ثبتِ تیکت ممکن نشد.')
    }
  }

  function pick(next: File | null) {
    const problem = next ? uploadProblem(next, TICKET_IMAGE_EXTENSIONS) : null
    setFileError(problem)
    if (!problem) setFile(next)
  }

  return (
    <Modal open title="تیکتِ تازه" onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField label="عنوان" error={errors.title?.message} {...register('title')} />
        <SelectField
          label="موضوع"
          placeholder="انتخاب کنید…"
          options={topics}
          error={errors.topic?.message}
          {...register('topic')}
        />
        <label
          className="flex flex-col gap-1.5 text-body"
          style={{ color: 'var(--text-secondary)' }}
        >
          متنِ درخواست
          <textarea
            {...register('body')}
            rows={6}
            placeholder="مشکل یا پرسشتان را با جزئیات بنویسید."
            className="field resize-y rounded-xl px-3 py-2 text-body"
          />
          {errors.body && (
            <span className="text-small" style={{ color: 'var(--color-danger)' }}>
              {errors.body.message}
            </span>
          )}
        </label>

        {file ? (
          <span
            className="flex items-center gap-2 rounded-lg px-3 py-2 text-small"
            style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
          >
            <Paperclip size={13} />
            <span className="flex-1 truncate">{file.name}</span>
            <button type="button" onClick={() => setFile(null)} aria-label="حذف تصویر">
              <X size={14} />
            </button>
          </span>
        ) : (
          <label
            className="flex cursor-pointer items-center gap-1.5 text-small"
            style={{ color: 'var(--color-brand-500)' }}
          >
            <Paperclip size={14} />
            افزودنِ تصویر (اختیاری، تا ۴ مگابایت)
            <input
              type="file"
              accept={acceptFor(TICKET_IMAGE_EXTENSIONS)}
              className="hidden"
              onChange={(e) => pick(e.target.files?.[0] ?? null)}
            />
          </label>
        )}
        {fileError && (
          <span className="text-small" style={{ color: 'var(--color-danger)' }}>
            {fileError}
          </span>
        )}

        <UploadProgress upload={upload} />

        <div className="mt-1 flex items-center gap-2">
          <button
            type="submit"
            disabled={isSubmitting}
            className="flex flex-1 items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {isSubmitting && <Loader2 size={15} className="animate-spin" />}
            ثبتِ تیکت
          </button>
          <button
            type="button"
            onClick={onClose}
            className="rounded-xl border px-5 py-2.5 text-body font-semibold"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
          >
            انصراف
          </button>
        </div>
      </form>
    </Modal>
  )
}
