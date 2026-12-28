import { useEffect, useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Loader2 } from 'lucide-react'
import { Modal } from '@/shared/ui/Modal'
import { SelectField, TextAreaField, TextField } from '@/shared/ui/Field'
import { api } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { TICKET_EXTENSIONS } from '@/shared/lib/upload'
import { DocumentPicker } from '@/shared/ui/DocumentPicker'
import { isUploadCancelled, useUpload } from '@/shared/hooks/useUpload'
import { UploadProgress } from '@/shared/ui/UploadProgress'
import { TICKET_BODY_MAX, TICKET_TITLE_MAX, type Option, type TicketSummary } from './ticketTypes'

const schema = z.object({
  title: z
    .string()
    .trim()
    .min(3, 'عنوان را کامل‌تر بنویسید')
    .max(TICKET_TITLE_MAX, 'عنوان بیش از حد طولانی است'),
  topic: z.string().min(1, 'موضوع را انتخاب کنید'),
  body: z
    .string()
    .trim()
    .min(10, 'درخواست را کامل‌تر بنویسید')
    .max(TICKET_BODY_MAX, 'متن بیش از حد طولانی است'),
})

type Values = z.infer<typeof schema>

/**
 * پیش‌نویسِ تیکت (۱۵/۶؛ سندِ داشبوردِ اولیه ۲.۳): بستنِ پنجره یا رفتن به بخشِ دیگر متنِ نیمه‌کاره را پاک نمی‌کند؛ پس از
 * ثبتِ موفق پاک می‌شود. پیوست نگه داشته نمی‌شود. `sessionStorage` می‌تواند خطا بدهد؛ آن‌وقت بی پیش‌نویس.
 */
const DRAFT_KEY = 'sakena.ticket-draft'

function readDraft(): Values {
  try {
    const raw = JSON.parse(sessionStorage.getItem(DRAFT_KEY) ?? 'null') as Partial<Values> | null
    return {
      title: typeof raw?.title === 'string' ? raw.title : '',
      topic: typeof raw?.topic === 'string' ? raw.topic : '',
      body: typeof raw?.body === 'string' ? raw.body : '',
    }
  } catch {
    return { title: '', topic: '', body: '' }
  }
}

function writeDraft(values: Values | null) {
  try {
    if (values && (values.title || values.topic || values.body))
      sessionStorage.setItem(DRAFT_KEY, JSON.stringify(values))
    else sessionStorage.removeItem(DRAFT_KEY)
  } catch {
    // بی پیش‌نویس هم کار می‌کند
  }
}

/**
 * ثبتِ تیکتِ تازه (۱۴/۴؛ سندِ اولیه ۱۱.۱): عنوان، موضوع، متن و تا پنج فایل، با پیشرفتِ ارسال و خطای هر فیلد.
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
  const [draft] = useState(readDraft)
  const [files, setFiles] = useState<File[]>([])
  const {
    register,
    handleSubmit,
    control,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: draft,
  })
  const [title, topic, body] = useWatch({ control, name: ['title', 'topic', 'body'] })

  useEffect(() => {
    writeDraft({ title, topic, body })
  }, [title, topic, body])

  async function onSubmit(values: Values) {
    const form = new FormData()
    Object.entries(values).forEach(([key, value]) => form.append(key, value))
    files.forEach((file) => form.append('attachments[]', file))
    try {
      const res = await upload.send((options) =>
        api<{ message: string; ticket: TicketSummary }>('/support/tickets', {
          method: 'POST',
          body: form,
          ...options,
        }),
      )
      writeDraft(null)
      onCreated(res.ticket, res.message)
    } catch (error) {
      if (isUploadCancelled(error)) return
      alertError(error, 'ثبت تیکت ممکن نشد.')
    }
  }

  return (
    <Modal open title="تیکت جدید" onClose={onClose}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3">
        <TextField
          label="عنوان"
          maxLength={TICKET_TITLE_MAX}
          count={title.length}
          error={errors.title?.message}
          {...register('title')}
        />
        <SelectField
          label="موضوع"
          placeholder="انتخاب کنید…"
          options={topics}
          error={errors.topic?.message}
          {...register('topic')}
        />
        <TextAreaField
          label="متن درخواست"
          rows={6}
          placeholder="مشکل یا پرسشتان را با جزئیات بنویسید."
          maxLength={TICKET_BODY_MAX}
          count={body.length}
          error={errors.body?.message}
          {...register('body')}
        />

        <DocumentPicker
          label="فایل‌های تیکت"
          title="عکس یا فایل مشکل را بگذارید (اختیاری)"
          files={files}
          onChange={setFiles}
          extensions={TICKET_EXTENSIONS}
        />

        <UploadProgress upload={upload} />

        <div className="mt-1 flex items-center gap-2">
          <button
            type="submit"
            disabled={isSubmitting}
            className="flex flex-1 items-center justify-center gap-2 rounded-xl py-2.5 text-body font-bold text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {isSubmitting && <Loader2 size={15} className="animate-spin" />}
            ثبت تیکت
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
