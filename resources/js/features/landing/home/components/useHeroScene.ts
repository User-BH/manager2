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

const SOFTWARE = /swiftshader|llvmpipe|softpipe|software|basic render/i

/**
 * بی WebGL یا بی کارتِ گرافیک چیزی برنمی‌گرداند؛ آن‌جا عکس می‌ماند و three اصلاً دانلود نمی‌شود.
 *
 * ⚠️ `failIfMajorPerformanceCaveat` به‌تنهایی بس نیست: کرومیومِ بی کارتِ گرافیک با وجودِ آن هم WebGL ِ نرم‌افزاری می‌دهد و صحنه
 * چند ثانیه کلِ صفحه را قفل می‌کرد (CI ِ 81fbf44). نامِ رندرکننده در کروم پشتِ افزونه است و در بقیه مستقیم.
 */
function openContext(canvas: HTMLCanvasElement) {
  const context = canvas.getContext('webgl2', {
    antialias: true,
    powerPreference: 'high-performance',
    failIfMajorPerformanceCaveat: true,
  })
  if (!context) return null
  let name = String(context.getParameter(context.RENDERER))
  if (name === 'WebKit WebGL') {
    const info = context.getExtension('WEBGL_debug_renderer_info')
    if (info) name = String(context.getParameter(info.UNMASKED_RENDERER_WEBGL))
  }
  return SOFTWARE.test(name) ? null : context
}

/** بارگذاریِ صحنه‌ی سه‌بعدی پس از آرام گرفتنِ صفحه، و روشن و خاموش کردنش با دیده شدن */
export function useHeroScene(reduced: boolean) {
  const rootRef = useRef<HTMLDivElement>(null)
  const canvasRef = useRef<HTMLCanvasElement>(null)
  const sceneRef = useRef<HeroScene | null>(null)
  const [stage, setStage] = useState<'loading' | 'live' | 'photo'>('loading')
  const ready = stage !== 'loading'

  useEffect(() => {
    const canvas = canvasRef.current
    if (!canvas) return
    let gone = false
    const stop = whenIdle(() => {
      const context = openContext(canvas)
      if (!context) {
        setStage('photo')
        return
      }
      void import('../scene/createHeroScene')
        .then(({ createHeroScene }) => {
          if (gone) return
          sceneRef.current = createHeroScene({
            canvas,
            context,
            reduced,
            initiallyLit,
            onReady: () => setStage('live'),
          })
        })
        .catch(() => {
          if (!gone) setStage('photo')
        })
    })
    // با از دست رفتنِ کارت گرافیک عکس پیدا می‌شود و با برگشتنش صحنه؛ three خودش منابع را از نو می‌سازد
    const lost = () => setStage('photo')
    const restored = () => {
      if (!sceneRef.current) return
      sceneRef.current.restored()
      setStage('live')
    }
    canvas.addEventListener('webglcontextlost', lost)
    canvas.addEventListener('webglcontextrestored', restored)
    return () => {
      gone = true
      stop()
      canvas.removeEventListener('webglcontextlost', lost)
      canvas.removeEventListener('webglcontextrestored', restored)
      sceneRef.current?.dispose()
      sceneRef.current = null
    }
  }, [reduced])

  // بیرون از دید فریمی کشیده نمی‌شود؛ کمی پیش از رسیدن به دید دوباره راه می‌افتد تا هیچ‌وقت ایستاده دیده نشود
  useEffect(() => {
    const node = rootRef.current
    if (!node || !ready) return
    const size =
      typeof ResizeObserver === 'undefined'
        ? null
        : new ResizeObserver(() => sceneRef.current?.resize())
    size?.observe(node)
    if (typeof IntersectionObserver === 'undefined') {
      sceneRef.current?.run(true)
      return () => size?.disconnect()
    }
    const view = new IntersectionObserver(
      (entries) => sceneRef.current?.run(entries[entries.length - 1].isIntersecting),
      { rootMargin: '250px' },
    )
    view.observe(node)
    return () => {
      size?.disconnect()
      view.disconnect()
    }
  }, [ready])

  return { rootRef, canvasRef, sceneRef, stage }
}
