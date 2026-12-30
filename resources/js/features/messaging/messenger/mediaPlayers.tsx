import { useEffect, useRef, useState } from 'react'
import { cn } from '@/shared/lib/cn'
import { toPersianDigits } from '@/shared/lib/format'
import { FullscreenIcon, PauseIcon, PlayIcon } from './chatIcons'
import { decodeVoice, fallbackPeaks, type VoiceShape } from './voiceShape'

/**
 * پخشِ صدا و ویدیو در حبابِ پیام («جزئیات ۶»، بندِ ۲): موجِ خودِ صدا، پیامِ ویدیوییِ گرد با حلقه‌ی پیشرفت و ویدیو با دکمه‌ی
 * پخشِ خودِ پیام‌رسان — نه پخش‌کننده‌ی مرورگر.
 */

/** یک صدا در هر لحظه: پخشِ دومی اولی را نگه می‌دارد */
let playing: HTMLMediaElement | null = null

function takeTurn(media: HTMLMediaElement) {
  if (playing && playing !== media) playing.pause()
  playing = media
}

export function clock(seconds: number): string {
  const whole = Number.isFinite(seconds) ? Math.max(0, Math.round(seconds)) : 0
  return toPersianDigits(`${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, '0')}`)
}

/**
 * ضبطِ مرورگر مدتِ فایل را در آن نمی‌نویسد (`Infinity`)؛ یک پرش به ته، مدت را پیدا می‌کند.
 */
function fixDuration(event: React.SyntheticEvent<HTMLMediaElement>) {
  const media = event.currentTarget
  if (media.duration !== Infinity) return
  media.addEventListener('timeupdate', () => (media.currentTime = 0), { once: true })
  media.currentTime = 1e7
}

/** وضعیتِ یک رسانه و کارهایش؛ خودِ عنصرِ `<audio>` یا `<video>` با `ref` و `bind` وصل می‌شود */
function useMedia<T extends HTMLMediaElement>(ref: React.RefObject<T | null>, knownDuration = 0) {
  const [state, setState] = useState({ playing: false, time: 0, duration: 0, failed: false })
  const duration = knownDuration || state.duration

  const patch = (next: Partial<typeof state>) => setState((current) => ({ ...current, ...next }))
  const measure = (media: T) =>
    Number.isFinite(media.duration) && patch({ duration: media.duration })

  const toggle = () => {
    const media = ref.current
    if (!media) return
    if (media.paused) {
      takeTurn(media)
      void media.play().catch(() => patch({ playing: false, failed: true }))
    } else {
      media.pause()
    }
  }

  const seek = (share: number) => {
    const media = ref.current
    if (!media || !duration) return
    media.currentTime = Math.min(0.999, Math.max(0, share)) * duration
    patch({ time: media.currentTime })
  }

  const setRate = (rate: number) => {
    if (ref.current) ref.current.playbackRate = rate
  }

  return {
    ...state,
    duration,
    progress: duration ? Math.min(1, state.time / duration) : 0,
    toggle,
    seek,
    setRate,
    bind: {
      onLoadedMetadata: (event: React.SyntheticEvent<T>) => {
        fixDuration(event)
        measure(event.currentTarget)
      },
      onDurationChange: (event: React.SyntheticEvent<T>) => measure(event.currentTarget),
      onTimeUpdate: (event: React.SyntheticEvent<T>) =>
        // پرشِ `fixDuration` به ته پیشرفت نیست
        event.currentTarget.currentTime < 1e6 && patch({ time: event.currentTarget.currentTime }),
      onPlay: () => patch({ playing: true, failed: false }),
      onPause: () => patch({ playing: false }),
      onEnded: (event: React.SyntheticEvent<T>) => {
        event.currentTarget.currentTime = 0
        patch({ playing: false, time: 0 })
      },
      onError: () => patch({ playing: false, failed: true }),
    },
  }
}

/** نوارِ جابه‌جایی: کلیک، کشیدن و کلیدهای جهت. زمانِ رسانه همیشه از چپ به راست است، در فارسی هم */
function SeekBar({
  label,
  progress,
  duration,
  onSeek,
  className,
  children,
}: {
  label: string
  progress: number
  duration: number
  onSeek: (share: number) => void
  className?: string
  children: React.ReactNode
}) {
  const at = (event: React.PointerEvent<HTMLDivElement>) => {
    const box = event.currentTarget.getBoundingClientRect()
    if (box.width > 0) onSeek((event.clientX - box.left) / box.width)
  }

  return (
    <div
      dir="ltr"
      role="slider"
      tabIndex={0}
      aria-label={label}
      aria-valuemin={0}
      aria-valuemax={100}
      aria-valuenow={Math.round(progress * 100)}
      aria-valuetext={`${clock(progress * duration)} از ${clock(duration)}`}
      className={cn('msg-seek', className)}
      onPointerDown={(event) => {
        event.currentTarget.setPointerCapture?.(event.pointerId)
        at(event)
      }}
      onPointerMove={(event) => event.buttons === 1 && at(event)}
      onKeyDown={(event) => {
        const step = { ArrowRight: 0.05, ArrowUp: 0.05, ArrowLeft: -0.05, ArrowDown: -0.05 }[
          event.key
        ]
        if (!step) return
        event.preventDefault()
        onSeek(progress + step)
      }}
    >
      {children}
    </div>
  )
}

const SPEEDS = [1, 1.5, 2]

/** پیامِ صوتی: دکمه‌ی پخش، موجِ خودِ صدا و زمان؛ فایلِ صوتیِ پیوست به‌جای موج، نام و نوارِ ساده دارد */
export function VoicePlayer({ url, name }: { url: string; name: string }) {
  const recorded = /^voice\.(webm|ogg|m4a|mp4)$/i.test(name)
  const [shape, setShape] = useState<VoiceShape | null>(null)
  const [speed, setSpeed] = useState(1)
  const mediaRef = useRef<HTMLAudioElement>(null)
  const media = useMedia(mediaRef, shape?.duration)
  const boxRef = useRef<HTMLDivElement>(null)

  // موج فقط وقتی ساخته می‌شود که پیام دیده شود؛ گفت‌وگوی پر از صدا همه را یک‌جا نمی‌گیرد
  useEffect(() => {
    const box = boxRef.current
    if (!recorded || !box) return
    let gone = false
    const read = () => void decodeVoice(url).then((found) => !gone && found && setShape(found))
    if (typeof IntersectionObserver === 'undefined') {
      read()
      return () => {
        gone = true
      }
    }
    const watcher = new IntersectionObserver((entries) => {
      if (!entries.some((entry) => entry.isIntersecting)) return
      watcher.disconnect()
      read()
    })
    watcher.observe(box)
    return () => {
      gone = true
      watcher.disconnect()
    }
  }, [recorded, url])

  const peaks = shape?.peaks ?? fallbackPeaks(url)

  return (
    <div ref={boxRef} className="msg-media msg-voice" data-playing={media.playing || undefined}>
      {/* eslint-disable-next-line jsx-a11y/media-has-caption -- پیامِ صوتیِ ساکن متنِ پیاده‌شده ندارد؛ کمبودِ ثبت‌شده در CANONICAL_INVENTORY (فاز ۱۴) */}
      <audio ref={mediaRef} src={url} preload="metadata" {...media.bind} />
      <button
        type="button"
        onClick={media.toggle}
        aria-label={`${media.playing ? 'توقف' : 'پخش'} ${recorded ? 'پیام صوتی' : name}`}
        className="msg-play"
      >
        {media.playing ? <PauseIcon size={22} /> : <PlayIcon size={22} />}
      </button>
      <div className="min-w-0 flex-1">
        {!recorded && <span className="block truncate text-small font-semibold">{name}</span>}
        <SeekBar
          label={recorded ? 'پیام صوتی' : name}
          progress={media.progress}
          duration={media.duration}
          onSeek={media.seek}
          className={recorded ? 'msg-wave' : 'msg-track'}
        >
          {recorded ? (
            peaks.map((peak, index) => (
              <span
                key={index}
                className="msg-wave-bar"
                data-done={index / peaks.length < media.progress || undefined}
                style={{ height: `${Math.round(18 + peak * 82)}%` }}
              />
            ))
          ) : (
            <span className="msg-track-fill" style={{ width: `${media.progress * 100}%` }} />
          )}
        </SeekBar>
        <span className="msg-voice-foot">
          <span className="tabular-nums">
            {media.failed
              ? 'پخش نشد'
              : media.time > 0
                ? `${clock(media.time)} / ${clock(media.duration)}`
                : clock(media.duration)}
          </span>
          {(media.playing || speed !== 1) && (
            <button
              type="button"
              className="msg-speed"
              aria-label={`سرعت پخش ${toPersianDigits(speed)} برابر`}
              onClick={() => {
                const next = SPEEDS[(SPEEDS.indexOf(speed) + 1) % SPEEDS.length]
                media.setRate(next)
                setSpeed(next)
              }}
            >
              {toPersianDigits(String(speed).replace('.', '٫'))}×
            </button>
          )}
        </span>
      </div>
    </div>
  )
}

/** محیطِ حلقه‌ی پیشرفت با شعاعِ ۴۸ از ۱۰۰ */
export const RING = 2 * Math.PI * 48

/** پیامِ ویدیویی: گرد، با حلقه‌ی پیشرفت؛ هنگامِ پخش کمی بزرگ‌تر */
export function VideoNote({ url }: { url: string }) {
  const mediaRef = useRef<HTMLVideoElement>(null)
  const media = useMedia(mediaRef)

  return (
    <div className="msg-media msg-note" data-playing={media.playing || undefined}>
      {/* eslint-disable-next-line jsx-a11y/media-has-caption -- کمبودِ ثبت‌شده در CANONICAL_INVENTORY (۱۰/۱۲) */}
      <video
        ref={mediaRef}
        src={url}
        playsInline
        preload="metadata"
        aria-label="پیام ویدیویی"
        {...media.bind}
      />
      <svg viewBox="0 0 100 100" className="msg-note-ring" aria-hidden="true">
        <circle cx="50" cy="50" r="48" />
        <circle
          cx="50"
          cy="50"
          r="48"
          className="msg-note-done"
          strokeDasharray={RING}
          strokeDashoffset={RING * (1 - media.progress)}
        />
      </svg>
      <button
        type="button"
        onClick={media.toggle}
        aria-label={media.playing ? 'توقف پیام ویدیویی' : 'پخش پیام ویدیویی'}
        className="msg-note-hit"
      >
        {!media.playing && (
          <span className="msg-cover-play">
            <PlayIcon size={26} />
          </span>
        )}
      </button>
      <span className="msg-duration">
        {media.failed
          ? 'پخش نشد'
          : clock(media.playing || media.time ? media.duration - media.time : media.duration)}
      </span>
    </div>
  )
}

/** ویدیوی پیوست: پوستر با دکمه‌ی پخش و مدت؛ هنگامِ پخش نوارِ جابه‌جایی و تمام‌صفحه */
export function VideoPlayer({ url, name }: { url: string; name: string }) {
  const mediaRef = useRef<HTMLVideoElement>(null)
  const media = useMedia(mediaRef)

  function fullscreen() {
    const video: (HTMLVideoElement & { webkitEnterFullscreen?: () => void }) | null =
      mediaRef.current
    if (!video) return
    // آیفون فقط خودِ ویدیو را تمام‌صفحه می‌کند، نه هر عنصری را
    if (video.requestFullscreen) void video.requestFullscreen().catch(() => undefined)
    else video.webkitEnterFullscreen?.()
  }

  return (
    <div className="msg-media msg-video" data-playing={media.playing || undefined}>
      {/* eslint-disable-next-line jsx-a11y/media-has-caption -- کمبودِ ثبت‌شده در CANONICAL_INVENTORY (۱۰/۱۲) */}
      <video
        ref={mediaRef}
        src={url}
        playsInline
        preload="metadata"
        aria-label={name}
        {...media.bind}
      />
      <button
        type="button"
        onClick={media.toggle}
        aria-label={`${media.playing ? 'توقف' : 'پخش'} ${name}`}
        className="msg-video-hit"
      >
        {!media.playing && (
          <span className="msg-cover-play">
            <PlayIcon size={28} />
          </span>
        )}
      </button>
      <div className="msg-video-bar">
        <span className="tabular-nums">
          {media.failed ? 'پخش نشد' : clock(media.time || media.duration)}
        </span>
        <SeekBar
          label={`زمان ${name}`}
          progress={media.progress}
          duration={media.duration}
          onSeek={media.seek}
          className="msg-track flex-1"
        >
          <span className="msg-track-fill" style={{ width: `${media.progress * 100}%` }} />
        </SeekBar>
        <button type="button" onClick={fullscreen} aria-label="تمام‌صفحه">
          <FullscreenIcon size={16} />
        </button>
      </div>
    </div>
  )
}

/** موجِ زنده‌ی میکروفون هنگامِ ضبط؛ مرورگری که نمی‌تواند، فقط زمان را نشان می‌دهد */
export function LiveWave({ stream }: { stream: MediaStream | null }) {
  const boxRef = useRef<HTMLSpanElement>(null)

  useEffect(() => {
    const box = boxRef.current
    if (!stream || !box || typeof AudioContext === 'undefined') return
    const context = new AudioContext()
    const analyser = context.createAnalyser()
    analyser.fftSize = 64
    context.createMediaStreamSource(stream).connect(analyser)
    const levels = new Uint8Array(analyser.frequencyBinCount)
    let frame = 0
    const draw = () => {
      analyser.getByteFrequencyData(levels)
      Array.from(box.children).forEach((bar, index) => {
        ;(bar as HTMLElement).style.height = `${15 + ((levels[index + 1] ?? 0) / 255) * 85}%`
      })
      frame = requestAnimationFrame(draw)
    }
    draw()
    return () => {
      cancelAnimationFrame(frame)
      void context.close()
    }
  }, [stream])

  return (
    <span ref={boxRef} dir="ltr" className="recorder-wave" aria-hidden="true">
      {Array.from({ length: 18 }, (_, index) => (
        <span key={index} />
      ))}
    </span>
  )
}
