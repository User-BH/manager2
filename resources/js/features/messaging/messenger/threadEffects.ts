import { useCallback, useEffect, useRef, useState } from 'react'

/**
 * پایینِ گفت‌وگو می‌ماند تا وقتی خواننده همان‌جاست: پیامِ تازه، تصویرِ دیررسیده، پیش‌نمایشِ پاسخ در کادرِ نوشتن یا باز شدنِ صفحه‌کلیدِ
 * گوشی جایش را عوض نمی‌کند. `stickRef` را خودِ فهرست با اسکرولِ خواننده به‌روز می‌کند.
 */
export function useStickToBottom(ready: boolean) {
  const listRef = useRef<HTMLDivElement>(null)
  const stickRef = useRef(true)

  /** رفتن به پایین؛ بی `force` فقط اگر خواننده همان‌جا بود */
  const scrollToBottom = useCallback((force = false) => {
    if (force) stickRef.current = true
    if (!stickRef.current) return
    requestAnimationFrame(() => {
      const el = listRef.current
      if (el) el.scrollTop = el.scrollHeight
    })
  }, [])

  useEffect(() => {
    const el = listRef.current
    if (!ready || !el || typeof ResizeObserver === 'undefined') return
    const observer = new ResizeObserver(() => {
      if (stickRef.current) el.scrollTop = el.scrollHeight
    })
    observer.observe(el)
    if (el.firstElementChild) observer.observe(el.firstElementChild)
    return () => observer.disconnect()
  }, [ready])

  return { listRef, stickRef, scrollToBottom }
}

/** پرسشِ دوره‌ای فقط وقتی تب دیده می‌شود؛ با برگشتن به تب همان لحظه یک بار */
export function useVisiblePolling(ready: boolean, poll: () => void, interval: number) {
  useEffect(() => {
    if (!ready) return

    let timer: ReturnType<typeof setInterval> | null = null
    const start = () => {
      if (timer === null) timer = setInterval(poll, interval)
    }
    const stop = () => {
      if (timer !== null) clearInterval(timer)
      timer = null
    }
    const onVisibility = () => {
      if (document.hidden) {
        stop()
      } else {
        poll()
        start()
      }
    }

    if (!document.hidden) start()
    document.addEventListener('visibilitychange', onVisibility)

    return () => {
      stop()
      document.removeEventListener('visibilitychange', onVisibility)
    }
  }, [ready, poll, interval])
}

const carriesFiles = (event: DragEvent) =>
  Array.from(event.dataTransfer?.types ?? []).includes('Files')

/**
 * کشیدن و انداختنِ فایل در گفت‌وگو، مثلِ تلگرام («جزئیات ۶»، بندِ ۲).
 *
 * روی کلِ پنجره گوش می‌دهد: فایلی که کنارِ گفت‌وگو رها شود هم مرورگر را از صفحه بیرون نمی‌برد. `dragging` فقط وقتی فایل روی
 * خودِ گفت‌وگوست.
 */
export function useFileDrop(enabled: boolean, onFiles: (files: File[]) => void) {
  const areaRef = useRef<HTMLDivElement>(null)
  const handler = useRef(onFiles)
  const [dragging, setDragging] = useState(false)

  useEffect(() => {
    handler.current = onFiles
  })

  useEffect(() => {
    if (!enabled) return

    const inside = (event: DragEvent) => Boolean(areaRef.current?.contains(event.target as Node))
    const over = (event: DragEvent) => {
      if (!carriesFiles(event)) return
      event.preventDefault()
      if (event.dataTransfer) event.dataTransfer.dropEffect = inside(event) ? 'copy' : 'none'
      setDragging(inside(event))
    }
    const leave = (event: DragEvent) => {
      // `relatedTarget` ِ تهی یعنی از خودِ پنجره بیرون رفت
      if (event.relatedTarget === null) setDragging(false)
    }
    const drop = (event: DragEvent) => {
      if (!carriesFiles(event)) return
      event.preventDefault()
      setDragging(false)
      const files = Array.from(event.dataTransfer?.files ?? [])
      if (inside(event) && files.length > 0) handler.current(files)
    }

    window.addEventListener('dragover', over)
    window.addEventListener('dragleave', leave)
    window.addEventListener('drop', drop)
    return () => {
      window.removeEventListener('dragover', over)
      window.removeEventListener('dragleave', leave)
      window.removeEventListener('drop', drop)
    }
  }, [enabled])

  return { areaRef, dragging: dragging && enabled }
}
