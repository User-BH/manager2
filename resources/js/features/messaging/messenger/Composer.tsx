import { useEffect, useImperativeHandle, useRef, useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FileText, Loader2, Paperclip, Pencil, Reply, Send, X } from 'lucide-react'
import { z } from 'zod'
import { alertError } from '@/shared/lib/alert'
import { cn } from '@/shared/lib/cn'
import { toPersianDigits } from '@/shared/lib/format'
import { EmojiPicker } from './EmojiPicker'
import { PollIcon } from './chatIcons'
import { PollComposer, emptyPoll, type PollDraft } from './PollComposer'
import { HoldRecorder, isRecordingSupported, type RecordMode } from './HoldRecorder'
import type { ChatMessage, UploadRules } from './types'

/**
 * پیش‌آگهیِ سقف و نوع (۱۰/۱۲) — همان قاعده‌ی سرور (`AttachmentPolicy`)، فقط تا کاربر پیش از آپلودِ طولانی بفهمد.
 * سرور خودش با محتوای فایل دوباره می‌سنجد. بی پاسخِ سرور، همان پیش‌فرض‌های `config/messenger.php`.
 */
const DEFAULT_UPLOADS: UploadRules = {
  limitsKb: {
    image: 20480,
    file: 102400,
    audio: 51200,
    video: 512000,
    voice: 1024,
    video_message: 20480,
  },
  extensions: [
    'jpg',
    'jpeg',
    'png',
    'webp',
    'gif',
    'mp4',
    'webm',
    'mov',
    'mp3',
    'm4a',
    'ogg',
    'wav',
    'aac',
    'pdf',
    'txt',
    'csv',
    'docx',
    'xlsx',
    'pptx',
    'doc',
    'xls',
  ],
}

function kindOf(name: string): 'image' | 'video' | 'audio' | 'file' {
  const extension = name.split('.').pop()?.toLowerCase() ?? ''
  if (['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(extension)) return 'image'
  if (['mp4', 'webm', 'mov'].includes(extension)) return 'video'
  if (['mp3', 'm4a', 'ogg', 'wav', 'aac'].includes(extension)) return 'audio'
  return 'file'
}

const messageSchema = z.object({ body: z.string().max(1000, 'پیام بیش از حد طولانی است') })
type MessageFormValues = z.infer<typeof messageSchema>

/** فایلِ هم‌زمان؛ هر کدام یک پیام می‌شود و سقفِ ارسال در دقیقه نباید با یک بار انداختن پر شود */
const MAX_FILES = 10

/** «۱٫۲ مگابایت» کنارِ نامِ فایلِ آماده‌ی ارسال */
function sizeLabel(bytes: number): string {
  const kb = bytes / 1024
  return kb < 1024
    ? `${toPersianDigits(Math.max(1, Math.round(kb)))} کیلوبایت`
    : `${toPersianDigits((kb / 1024).toFixed(1).replace('.', '٫'))} مگابایت`
}

/** آنچه برای ارسال آماده است — «دوباره» عیناً همین را با همان شناسه می‌فرستد. */
export interface OutgoingDraft {
  body: string
  attachment: File | null
  /** پیوست پیامِ صوتی است (فیلدِ `voice`، نه `attachment`). */
  voice: boolean
  /** پیوست پیامِ ویدیوییِ ضبط‌شده است (فیلدِ `video_message`، ۱۰/۱۲). */
  videoMessage?: boolean
  poll: PollDraft | null
  replyTo: ChatMessage | null
  /** هدایتِ پیامِ گفت‌وگوی دیگر به این‌جا: نسخه‌اش را سرور می‌سازد */
  forward?: ChatMessage
}

/** پاسخ به یک پیام، یا ویرایشِ پیامِ خود (مرحلهٔ ۶ · فاز ۱۴). */
export type ComposeTarget = { mode: 'reply' | 'edit'; message: ChatMessage } | null

/**
 * نوشتنِ پیام (مرحلهٔ ۶ · فاز ۱۲ و ۱۴).
 *
 * از `ConversationThread` جدا شد تا حالتِ فرم، پیوست، نظرسنجی و ضبط کنارِ
 * حالتِ فهرستِ پیام‌ها انباشته نشود.
 *
 * ⚠️ منتظرِ تحویل می‌ماند تا دکمه در این فاصله خاموش باشد: دوبار-کلیک همان
 * متن را با دو شناسه‌ی جدا دو بار می‌فرستاد (قراردادِ فرم‌ها).
 */
export function Composer({
  pollBlocked = null,
  dropRef,
  uploads = DEFAULT_UPLOADS,
  target,
  onCancelTarget,
  onSend,
  onEdit,
  onNotice,
}: {
  /** چرا این شخص این‌جا نظرسنجی نمی‌سازد؛ null یعنی می‌سازد. دکمه همیشه هست («جزئیات ۶»، بندِ ۲) */
  pollBlocked?: string | null
  /** گفت‌وگو فایل‌های انداخته‌شده را از همین‌جا به پیوست‌ها می‌دهد */
  dropRef?: React.Ref<(files: File[]) => void>
  /** سقف و پسوندهای سرور (۱۰/۱۲) */
  uploads?: UploadRules
  target: ComposeTarget
  onCancelTarget: () => void
  onSend: (draft: OutgoingDraft) => Promise<void>
  onEdit: (message: ChatMessage, body: string) => Promise<void>
  onNotice: (message: string | null) => void
}) {
  const [files, setFiles] = useState<File[]>([])
  const [pollDraft, setPollDraft] = useState<PollDraft | null>(null)
  // دکمه‌ی ضبط با کلیک میانِ صدا و ویدیو می‌رود («جزئیات ۵»، بندِ ۱۲)
  const [recordMode, setRecordMode] = useState<RecordMode>('voice')
  const fileInputRef = useRef<HTMLInputElement>(null)
  const textareaRef = useRef<HTMLTextAreaElement | null>(null)

  const {
    register,
    handleSubmit,
    reset,
    setValue,
    setError: setFormError,
    control,
    formState: { errors, isSubmitting },
  } = useForm<MessageFormValues>({
    resolver: zodResolver(messageSchema),
    defaultValues: { body: '' },
  })

  const editing = target?.mode === 'edit' ? target.message : null

  // ویرایش: متنِ همان پیام در کادر؛ پاسخ: فقط فوکوس
  useEffect(() => {
    if (editing) setValue('body', editing.body ?? '')
    if (target) textareaRef.current?.focus()
  }, [target, editing, setValue])

  function insertEmoji(emoji: string) {
    const field = textareaRef.current
    if (!field) return
    const start = field.selectionStart ?? field.value.length
    const end = field.selectionEnd ?? start
    setValue('body', field.value.slice(0, start) + emoji + field.value.slice(end), {
      shouldValidate: true,
    })
    requestAnimationFrame(() => {
      field.focus()
      field.setSelectionRange(start + emoji.length, start + emoji.length)
    })
  }

  /** پیوست از دکمه، انداختن در گفت‌وگو یا چسباندن؛ فایلِ ناپذیرفته کنار می‌ماند و بقیه می‌آیند */
  function addFiles(picked: File[]) {
    if (picked.length === 0) return
    const refused = picked.map(refusal)
    const accepted = picked.filter((_, index) => refused[index] === null)
    const room = MAX_FILES - files.length
    onNotice(
      refused.find((reason) => reason !== null) ??
        (accepted.length > room
          ? `هر بار حداکثر ${toPersianDigits(MAX_FILES)} فایل فرستاده می‌شود.`
          : null),
    )
    if (accepted.length > 0) setFiles((current) => [...current, ...accepted].slice(0, MAX_FILES))
  }

  function refusal(file: File): string | null {
    const extension = file.name.split('.').pop()?.toLowerCase() ?? ''
    if (!uploads.extensions.includes(extension)) return 'این نوع فایل پذیرفته نیست.'
    const limitKb = uploads.limitsKb[kindOf(file.name)]
    return file.size > limitKb * 1024
      ? `حجم فایل از سقف ${toPersianDigits(Math.round(limitKb / 1024))} مگابایت بیشتر است.`
      : null
  }

  // انداختنِ فایل هنگامِ ویرایشِ پیام پیوستی نمی‌سازد؛ ویرایش فقط متن است
  useImperativeHandle(dropRef, () => (picked: File[]) => {
    if (!editing) addFiles(picked)
  })

  /**
   * پیامِ صوتی یا ویدیوییِ ضبط‌شده همان لحظه‌ی رها کردن فرستاده می‌شود (بندهای ۴۴ و ۴۵) — نه پیوستی که باید دوباره
   * «ارسال» شود. پاسخ به پیام اگر انتخاب شده، همراهش می‌رود.
   */
  async function sendRecorded(file: File, kind: 'voice' | 'video_message') {
    const limitKb = uploads.limitsKb[kind]
    if (file.size > limitKb * 1024) {
      onNotice(`ضبط از سقف ${Math.round(limitKb / 1024) || 1} مگابایت بیشتر شد.`)
      return
    }
    onNotice(null)
    await onSend({
      body: '',
      attachment: file,
      voice: kind === 'voice',
      videoMessage: kind === 'video_message',
      poll: null,
      replyTo: target?.mode === 'reply' ? target.message : null,
    })
  }

  async function onSubmit(values: MessageFormValues) {
    if (editing) {
      if (!values.body.trim() && !editing.attachment && !editing.poll) {
        setFormError('body', { message: 'متن پیام را وارد کنید' })
        return
      }
      try {
        await onEdit(editing, values.body)
        reset()
      } catch (error) {
        alertError(error, 'ویرایش پیام ثبت نشد.')
      }
      return
    }

    const hasPoll = Boolean(pollDraft?.question.trim())

    if (!values.body.trim() && files.length === 0 && !hasPoll) {
      setFormError('body', { message: 'متن پیام را وارد کنید' })
      return
    }
    if (hasPoll && pollDraft!.options.filter((o) => o.text.trim()).length < 2) {
      onNotice('نظرسنجی باید حداقل دو گزینه داشته باشد.')
      return
    }

    const replyTo = target?.mode === 'reply' ? target.message : null
    const sending = files

    onNotice(null)
    reset()
    setFiles([])
    setPollDraft(null)

    // هر فایل یک پیام؛ متن، پاسخ و نظرسنجی همراهِ اولی
    await onSend({
      body: values.body,
      attachment: sending[0] ?? null,
      voice: false,
      poll: hasPoll ? pollDraft : null,
      replyTo,
    })
    for (const file of sending.slice(1)) {
      await onSend({ body: '', attachment: file, voice: false, poll: null, replyTo: null })
    }
  }

  const bodyField = register('body')
  const body = useWatch({ control, name: 'body' }) ?? ''
  const recording = isRecordingSupported()
  // دکمه‌ی اصلی: ضبطِ صدا فقط وقتی هیچ چیزِ آماده‌ی ارسالی نیست (و مرورگر ضبط دارد)
  const showRecorder = recording && !editing && files.length === 0 && !pollDraft && !body.trim()

  return (
    <div className="flex flex-col">
      {target && (
        <div
          className="mb-2 flex items-center gap-2 rounded-lg px-3 py-2 text-small"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
        >
          {editing ? <Pencil size={13} /> : <Reply size={13} />}
          <span className="min-w-0 flex-1 truncate">
            {editing
              ? 'ویرایش پیام'
              : `پاسخ به ${target.message.authorName}: ${target.message.body ?? ''}`}
          </span>
          <button
            type="button"
            onClick={() => {
              if (editing) reset()
              onCancelTarget()
            }}
            aria-label={editing ? 'لغو ویرایش' : 'لغو پاسخ'}
          >
            <X size={14} />
          </button>
        </div>
      )}

      {pollDraft && !pollBlocked && !editing && (
        <PollComposer
          draft={pollDraft}
          onChange={setPollDraft}
          onClose={() => setPollDraft(null)}
        />
      )}

      {files.length > 0 && !editing && (
        <ul className="mb-2 flex flex-wrap gap-2" aria-label="فایل‌های آماده‌ی ارسال">
          {files.map((file, index) => (
            <li key={`${file.name}-${file.lastModified}-${file.size}`} className="file-chip">
              <span className="file-chip-icon">
                <FileText size={16} />
              </span>
              <span className="min-w-0">
                <span className="block truncate text-small font-semibold" dir="auto">
                  {file.name}
                </span>
                <span className="block text-tiny" style={{ color: 'var(--text-tertiary)' }}>
                  {sizeLabel(file.size)}
                </span>
              </span>
              <button
                type="button"
                onClick={() => setFiles((current) => current.filter((_, at) => at !== index))}
                aria-label={`حذف پیوست ${file.name}`}
                className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full"
              >
                <X size={14} />
              </button>
            </li>
          ))}
        </ul>
      )}

      {/*
       * یک ردیف (۱۲/۷، بندهای ۴۴ و ۴۵): اموجی، متن، پیوست و نظرسنجی درونِ کادر؛ کنارش دکمه‌ی اصلی — ضبطِ صدا یا ویدیو تا کادر
       * خالی است و «ارسال» از نخستین نویسه، پیوست یا نظرسنجی. همه‌ی دکمه‌ها دست‌کم ۳۶ پیکسل.
       */}
      <form
        onSubmit={(event) => void handleSubmit(onSubmit)(event)}
        className="flex items-end gap-2"
      >
        <div className="field composer-field flex min-w-0 flex-1 items-end gap-0.5 px-1">
          <div className="py-1">
            <EmojiPicker onPick={insertEmoji} />
          </div>
          <textarea
            rows={1}
            aria-label="متن پیام"
            placeholder="پیام…"
            className="composer-input min-w-0 flex-1 resize-none bg-transparent px-1 py-2.5 text-body"
            style={{ color: 'var(--text-primary)' }}
            aria-invalid={Boolean(errors.body) || undefined}
            onPaste={(event) => {
              const pasted = Array.from(event.clipboardData?.files ?? [])
              if (pasted.length === 0 || editing) return
              event.preventDefault()
              addFiles(pasted)
            }}
            {...bodyField}
            ref={(element) => {
              bodyField.ref(element)
              textareaRef.current = element
            }}
          />
          {!editing && (
            <div className="flex items-center py-1">
              <button
                type="button"
                onClick={() => fileInputRef.current?.click()}
                aria-label="پیوست فایل"
                title="پیوست فایل"
                className="flex h-9 w-9 items-center justify-center rounded-full"
                style={{ color: 'var(--text-tertiary)' }}
              >
                <Paperclip size={18} />
              </button>
              <input
                ref={fileInputRef}
                type="file"
                multiple
                accept={uploads.extensions.map((extension) => `.${extension}`).join(',')}
                className="hidden"
                onChange={(event) => {
                  addFiles(Array.from(event.target.files ?? []))
                  event.target.value = ''
                }}
              />
              <button
                type="button"
                onClick={() => {
                  if (pollBlocked) onNotice(pollBlocked)
                  else setPollDraft((draft) => (draft ? null : emptyPoll()))
                }}
                aria-label="نظرسنجی"
                aria-pressed={pollDraft !== null}
                // `aria-disabled` نه `disabled`: دلیلِ خاموش بودن با نشانگر و لمس گفته می‌شود
                aria-disabled={pollBlocked !== null || undefined}
                title={pollBlocked ?? 'نظرسنجی'}
                className={cn(
                  'flex h-9 w-9 items-center justify-center rounded-full',
                  pollBlocked && 'cursor-not-allowed opacity-40',
                )}
                style={{ color: pollDraft ? 'var(--color-brand-500)' : 'var(--text-tertiary)' }}
              >
                <PollIcon size={18} />
              </button>
            </div>
          )}
        </div>

        {showRecorder ? (
          <HoldRecorder
            mode={recordMode}
            onToggle={() => {
              onNotice(null)
              setRecordMode((mode) => (mode === 'voice' ? 'video' : 'voice'))
            }}
            onRecorded={(file) =>
              void sendRecorded(file, recordMode === 'voice' ? 'voice' : 'video_message')
            }
            onError={onNotice}
          />
        ) : (
          <button
            type="submit"
            disabled={isSubmitting}
            aria-label={editing ? 'ذخیره‌ی ویرایش' : 'ارسال پیام'}
            className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-white disabled:opacity-60"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {isSubmitting ? <Loader2 size={19} className="animate-spin" /> : <Send size={19} />}
          </button>
        )}
      </form>
      {errors.body && (
        <p className="mt-1 text-small" style={{ color: 'var(--color-danger)' }}>
          {errors.body.message}
        </p>
      )}
    </div>
  )
}
