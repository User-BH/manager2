import { useEffect, useRef, useState } from 'react'
import { Mic } from 'lucide-react'
import { cn } from '@/shared/lib/cn'
import { LiveWave, RING, clock } from './mediaPlayers'

/** هر دو: یک دقیقه، مثلِ پیام‌رسان‌های آشنا. */
export const MAX_RECORD_SECONDS = 60

/** کشیدنِ انگشت بیش از این (پیکسل) به کنار یعنی «لغو» (بندهای ۴۴ و ۴۵). */
export const CANCEL_DISTANCE = 80

/** رها کردنِ زودتر از این یعنی لمسِ اتفاقی، نه پیام. */
export const MIN_RECORD_MS = 400

/** تا این اندازه «کلیک» است و صدا و ویدیو را جابه‌جا می‌کند؛ بیشتر، «نگه داشتن» و ضبط («جزئیات ۵»، بندِ ۱۲) */
export const HOLD_MS = 250

export type RecordMode = 'voice' | 'video'

const FORMATS: Record<RecordMode, [mime: string, extension: string][]> = {
  voice: [
    ['audio/webm;codecs=opus', 'webm'],
    ['audio/ogg;codecs=opus', 'ogg'],
    ['audio/mp4', 'm4a'],
  ],
  video: [
    ['video/webm;codecs=vp8,opus', 'webm'],
    ['video/webm', 'webm'],
    ['video/mp4', 'mp4'],
  ],
}

export function isRecordingSupported(): boolean {
  return (
    typeof MediaRecorder !== 'undefined' &&
    typeof navigator !== 'undefined' &&
    typeof navigator.mediaDevices?.getUserMedia === 'function'
  )
}

/**
 * «نگه دار، ضبط کن، رها کن، فرستاده شد» — پیامِ صوتی و ویدیویی (مرحلهٔ ۱۰ · فاز ۱۲؛ بندهای ۴۴ و ۴۵).
 *
 * - **کلیکِ کوتاه:** آیکونِ صدا به ویدیو و برعکس، مثلِ تلگرام (`onToggle`).
 * - **انگشت یا موشواره:** نگه داشتن شروع می‌کند، رها کردن می‌فرستد. کشیدن بیش از `CANCEL_DISTANCE` به کنار، پیش از رها
 *   کردن، لغو است و هیچ چیزی فرستاده نمی‌شود — `pointercancel` (تماسِ تلفن، اسکرول) هم.
 * - **کیبورد:** زدن و نگه داشتنِ Space یا Enter همان، و Escape لغو.
 * - رها کردنِ زودتر از `MIN_RECORD_MS` فقط راهنما می‌گوید؛ رها کردن پیش از آماده‌شدنِ میکروفون یا دوربین (بارِ اول،
 *   وقتی مرورگر اجازه می‌پرسد) هم چیزی نمی‌فرستد و می‌گوید دوباره نگه دارید.
 *
 * ترکِ صفحه وسطِ ضبط: میکروفون و دوربین بسته می‌شوند و چیزی فرستاده نمی‌شود.
 */
export function HoldRecorder({
  mode,
  onToggle,
  onRecorded,
  onError,
}: {
  mode: RecordMode
  onToggle: () => void
  onRecorded: (file: File) => void
  onError: (message: string | null) => void
}) {
  const [seconds, setSeconds] = useState<number | null>(null)
  const [stream, setStream] = useState<MediaStream | null>(null)
  const [cancelArmed, setCancelArmed] = useState(false)
  const recorderRef = useRef<MediaRecorder | null>(null)
  const streamRef = useRef<MediaStream | null>(null)
  const holdRef = useRef<ReturnType<typeof setTimeout> | null>(null)
  const discardRef = useRef(false)
  const releasedRef = useRef(false)
  const startedAtRef = useRef(0)
  const originXRef = useRef(0)
  const label = mode === 'voice' ? 'پیام صوتی' : 'پیام ویدیویی'

  const releaseDevices = () => {
    streamRef.current?.getTracks().forEach((track) => track.stop())
    streamRef.current = null
    recorderRef.current = null
    setStream(null)
    setSeconds(null)
    setCancelArmed(false)
  }

  useEffect(
    () => () => {
      discardRef.current = true
      releasedRef.current = true
      if (holdRef.current) clearTimeout(holdRef.current)
      if (recorderRef.current?.state === 'recording') recorderRef.current.stop()
      streamRef.current?.getTracks().forEach((track) => track.stop())
    },
    [],
  )

  useEffect(() => {
    if (seconds === null) return
    if (seconds >= MAX_RECORD_SECONDS) {
      finish(false)
      return
    }
    const timer = setTimeout(() => setSeconds((s) => (s === null ? null : s + 1)), 1000)
    return () => clearTimeout(timer)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [seconds])

  async function start() {
    releasedRef.current = false
    discardRef.current = false
    const format = FORMATS[mode].find(([mime]) => MediaRecorder.isTypeSupported(mime))

    let opened: MediaStream
    try {
      opened = await navigator.mediaDevices.getUserMedia(
        mode === 'voice'
          ? { audio: true }
          : { audio: true, video: { facingMode: 'user', width: 480, height: 480 } },
      )
    } catch (error) {
      onError(deviceError(mode, error))
      return
    }

    // رها شد پیش از آن‌که دستگاه آماده شود: چیزی ضبط نمی‌شود
    if (releasedRef.current) {
      opened.getTracks().forEach((track) => track.stop())
      onError(`دستگاه آماده است؛ برای ضبط ${label} دکمه را نگه دارید.`)
      return
    }

    const recorder = new MediaRecorder(opened, {
      ...(format ? { mimeType: format[0] } : {}),
      ...(mode === 'voice' ? { audioBitsPerSecond: 32_000 } : { videoBitsPerSecond: 600_000 }),
    })
    const chunks: Blob[] = []

    recorder.ondataavailable = (event) => {
      if (event.data.size > 0) chunks.push(event.data)
    }
    recorder.onstop = () => {
      const fallback = mode === 'voice' ? 'audio/webm' : 'video/webm'
      const type = (recorder.mimeType || format?.[0] || fallback).split(';')[0] ?? fallback
      const extension = format?.[1] ?? 'webm'
      releaseDevices()
      if (discardRef.current || chunks.length === 0) return
      onRecorded(
        new File(chunks, `${mode === 'voice' ? 'voice' : 'video-message'}.${extension}`, { type }),
      )
    }

    streamRef.current = opened
    setStream(opened)
    recorderRef.current = recorder
    startedAtRef.current = Date.now()
    recorder.start()
    onError(null)
    setSeconds(0)
  }

  /** رها کردن: فرستادن، یا — اگر لغو خواسته شده یا خیلی کوتاه بود — دور ریختن */
  function finish(cancel: boolean) {
    releasedRef.current = true
    const recorder = recorderRef.current
    if (!recorder) return

    const tooShort = Date.now() - startedAtRef.current < MIN_RECORD_MS
    if (tooShort && !cancel) onError(`برای ضبط ${label} دکمه را نگه دارید.`)
    discardRef.current = cancel || tooShort
    if (recorder.state === 'recording') recorder.stop()
  }

  function press() {
    releasedRef.current = false
    holdRef.current = setTimeout(() => {
      holdRef.current = null
      void start()
    }, HOLD_MS)
  }

  /** رها شد: پیش از `HOLD_MS` یک کلیک بود، پس از آن پایانِ ضبط */
  function release(cancel: boolean) {
    if (holdRef.current) {
      clearTimeout(holdRef.current)
      holdRef.current = null
      if (!cancel) onToggle()
      return
    }
    finish(cancel)
  }

  const recording = seconds !== null

  return (
    <div className="relative">
      {recording && (
        <div
          className="recorder-status absolute bottom-full mb-3 flex items-center gap-2 rounded-xl px-3 py-2 text-small shadow-lg"
          style={{ backgroundColor: 'var(--surface-raised)', color: 'var(--text-primary)' }}
          role="status"
        >
          {mode === 'video' && (
            <span className="recorder-round">
              <video
                // عنصر پس از آماده‌شدنِ دوربین ساخته می‌شود؛ پیوندِ تصویر همین‌جاست، نه در `start`
                ref={(element) => {
                  if (element && element.srcObject !== streamRef.current)
                    element.srcObject = streamRef.current
                }}
                muted
                playsInline
                autoPlay
                className="recorder-preview rounded-full object-cover"
                aria-hidden="true"
              />
              <svg viewBox="0 0 100 100" className="msg-note-ring" aria-hidden="true">
                <circle cx="50" cy="50" r="48" />
                <circle
                  cx="50"
                  cy="50"
                  r="48"
                  className="msg-note-done"
                  strokeDasharray={RING}
                  strokeDashoffset={RING * (1 - seconds / MAX_RECORD_SECONDS)}
                />
              </svg>
            </span>
          )}
          <span className="flex items-center gap-2.5 whitespace-nowrap">
            <span
              className="h-2 w-2 animate-pulse rounded-full"
              style={{ backgroundColor: 'var(--color-danger)' }}
              aria-hidden="true"
            />
            <span className="tabular-nums">{clock(seconds)}</span>
            {mode === 'voice' && <LiveWave stream={stream} />}
            <span style={{ color: cancelArmed ? 'var(--color-danger)' : 'var(--text-tertiary)' }}>
              {cancelArmed ? 'رها کنید تا لغو شود' : 'برای لغو به کنار بکشید'}
            </span>
          </span>
        </div>
      )}
      <button
        type="button"
        aria-label={`${label}: برای ضبط نگه دارید، برای ${mode === 'voice' ? 'ویدیو' : 'صدا'} بزنید`}
        aria-pressed={recording}
        className={cn(
          'flex h-11 w-11 shrink-0 touch-none select-none items-center justify-center rounded-full text-white',
          recording && 'recorder-live',
        )}
        style={{ backgroundColor: recording ? 'var(--color-danger)' : 'var(--color-brand-500)' }}
        // منوی «نگه داشتنِ لمسی» ِ مرورگر وسطِ ضبط باز نشود
        onContextMenu={(event) => event.preventDefault()}
        onPointerDown={(event) => {
          if (event.button !== 0) return
          event.preventDefault()
          originXRef.current = event.clientX
          event.currentTarget.setPointerCapture?.(event.pointerId)
          press()
        }}
        onPointerMove={(event) => {
          if (!recorderRef.current) return
          setCancelArmed(Math.abs(event.clientX - originXRef.current) > CANCEL_DISTANCE)
        }}
        onPointerUp={(event) =>
          release(Math.abs(event.clientX - originXRef.current) > CANCEL_DISTANCE)
        }
        onPointerCancel={() => release(true)}
        onKeyDown={(event) => {
          if (event.key === 'Escape') {
            release(true)
            return
          }
          if (event.key !== ' ' && event.key !== 'Enter') return
          event.preventDefault()
          if (!event.repeat) press()
        }}
        onKeyUp={(event) => {
          if (event.key !== ' ' && event.key !== 'Enter') return
          event.preventDefault()
          release(false)
        }}
      >
        {mode === 'voice' ? <Mic size={20} /> : <CameraIcon />}
      </button>
    </div>
  )
}

/** چرا ضبط شروع نشد: اجازه، نبودِ دستگاه یا در دستِ برنامه‌ی دیگر — هر کدام کارِ دیگری از کاربر می‌خواهد */
function deviceError(mode: RecordMode, error: unknown): string {
  const device = mode === 'voice' ? 'میکروفون' : 'دوربین یا میکروفون'
  switch ((error as { name?: string } | null)?.name) {
    case 'NotFoundError':
    case 'OverconstrainedError':
      return `روی این دستگاه ${device} پیدا نشد.`
    case 'NotReadableError':
      return `${device} در دست برنامه‌ی دیگری است؛ آن را ببندید و دوباره امتحان کنید.`
    default:
      return `دسترسی به ${device} داده نشد؛ از نشان قفل کنار آدرس سایت اجازه بدهید.`
  }
}

/**
 * دوربین — درون‌خطی، نه آیکونِ lucide: آیکونِ تازه چانکِ مشترکِ آیکون‌ها را بزرگ می‌کرد که صفحه‌ی پشتیبانی هم بارش
 * می‌کند (`bundleBudget`)؛ این فقط در چانکِ تنبلِ پیام‌رسان است.
 */
function CameraIcon() {
  return (
    <svg
      width="20"
      height="20"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      <rect x="2" y="6" width="14" height="12" rx="2" />
      <path d="m16 10 6-3v10l-6-3" />
    </svg>
  )
}
