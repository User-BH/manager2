import { useEffect, useRef, useState } from 'react'
import type { HeroScene } from '../scene/createHeroScene'
import { initiallyLit } from '../scene/layout'

const whenIdle = (task: () => void) => {
  if (typeof requestIdleCallback === 'function') {
    const id = requestIdleCallback(task, { timeout: 2500 })
    return () => cancelIdleCallback(id)
  }
  const id = window.setTimeout(task, 300)
  return () => window.clearTimeout(id)
}

/** بارگذاریِ صحنه‌ی سه‌بعدی پس از آرام گرفتنِ صفحه، و روشن و خاموش کردنش با دیده شدن */
export function useHeroScene(reduced: boolean) {
  const rootRef = useRef<HTMLDivElement>(null)
  const canvasRef = useRef<HTMLCanvasElement>(null)
  const sceneRef = useRef<HeroScene | null>(null)
  const [stage, setStage] = useState<'loading' | 'live' | 'photo'>('loading')
  const [seen, setSeen] = useState(() => typeof IntersectionObserver === 'undefined')
  const ready = stage !== 'loading'

  useEffect(() => {
    const canvas = canvasRef.current
    if (!canvas) return
    let gone = false
    const stop = whenIdle(() => {
      void import('../scene/createHeroScene')
        .then(({ createHeroScene }) => {
          if (gone) return
          sceneRef.current = createHeroScene({
            canvas,
            reduced,
            initiallyLit,
            onReady: () => setStage('live'),
            onTooSlow: () => {
              sceneRef.current?.dispose()
              sceneRef.current = null
              setStage('photo')
            },
          })
        })
        .catch(() => {
          if (!gone) setStage('photo')
        })
    })
    // با از دست رفتنِ کارت گرافیک عکس دوباره پیدا می‌شود
    const lost = () => setStage('photo')
    canvas.addEventListener('webglcontextlost', lost)
    return () => {
      gone = true
      stop()
      canvas.removeEventListener('webglcontextlost', lost)
      sceneRef.current?.dispose()
      sceneRef.current = null
    }
  }, [reduced])

  // روی موبایل ساختمان زیرِ متن است؛ داستان وقتی شروع می‌شود که دیده شود. بیرون از دید هیچ فریمی کشیده نمی‌شود
  useEffect(() => {
    const node = rootRef.current
    if (!node || !ready) return
    let visible = typeof IntersectionObserver === 'undefined'
    const apply = () => sceneRef.current?.run(visible && !document.hidden)
    apply()
    document.addEventListener('visibilitychange', apply)
    const size =
      typeof ResizeObserver === 'undefined'
        ? null
        : new ResizeObserver(() => sceneRef.current?.resize())
    size?.observe(node)
    const view =
      typeof IntersectionObserver === 'undefined'
        ? null
        : new IntersectionObserver(
            (entries) => {
              const entry = entries[entries.length - 1]
              visible = entry.isIntersecting
              if (entry.isIntersecting && (entry.intersectionRatio ?? 1) >= 0.5) setSeen(true)
              apply()
            },
            { threshold: [0, 0.5] },
          )
    view?.observe(node)
    return () => {
      document.removeEventListener('visibilitychange', apply)
      size?.disconnect()
      view?.disconnect()
    }
  }, [ready])

  return { rootRef, canvasRef, sceneRef, stage, seen }
}
