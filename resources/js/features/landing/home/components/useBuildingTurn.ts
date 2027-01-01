import { useEffect, useRef, useState } from 'react'
import type { PointerEvent, RefObject } from 'react'
import type { HeroScene } from '../scene/createHeroScene'

const HOLD_MS = 110
const TAP_SLOP = 6
/** تا این مدت پس از آخرین چرخاندن، کشیدن به هر جهتی ساختمان را می‌چرخاند */
const ENGAGED_MS = 2500
/** انگشتی که از این تندتر بالا یا پایین می‌رود صفحه را اسکرول می‌کند (نسبتِ عمودی به افقی) */
const STEEP = 1.7

interface Press {
  x: number
  y: number
  turning: boolean
}

/** چرخاندنِ ساختمان با ماوس و انگشت */
export function useBuildingTurn(sceneRef: RefObject<HeroScene | null>) {
  const stageRef = useRef<HTMLButtonElement>(null)
  const pressRef = useRef<Press | null>(null)
  const draggedRef = useRef(false)
  const turnedAt = useRef(-Infinity)
  const [turned, setTurned] = useState(false)

  /*
   * انگشت: کشیدنِ افقی و مورب، یا یک لحظه نگه داشتن و کشیدن به هر طرف، ساختمان را می‌چرخاند؛ کشیدنِ تندِ کاملاً عمودی مثلِ همیشه
   * صفحه را اسکرول می‌کند. بی این قاعده، روی موبایل که ساختمان تمام‌عرض است کاربر در آن گیر می‌افتاد.
   */
  useEffect(() => {
    const node = stageRef.current
    if (!node) return
    let timer = 0
    const begin = () => {
      window.clearTimeout(timer)
      timer = window.setTimeout(() => {
        if (pressRef.current) pressRef.current.turning = true
      }, HOLD_MS)
    }
    const end = () => window.clearTimeout(timer)
    const move = (event: TouchEvent) => {
      if (pressRef.current?.turning && event.cancelable) event.preventDefault()
    }
    node.addEventListener('touchstart', begin, { passive: true })
    node.addEventListener('touchmove', move, { passive: false })
    node.addEventListener('touchend', end)
    node.addEventListener('touchcancel', end)
    return () => {
      end()
      node.removeEventListener('touchstart', begin)
      node.removeEventListener('touchmove', move)
      node.removeEventListener('touchend', end)
      node.removeEventListener('touchcancel', end)
    }
  }, [])

  const finish = () => {
    if (!pressRef.current) return
    pressRef.current = null
    if (draggedRef.current) turnedAt.current = performance.now()
    sceneRef.current?.release()
  }

  const onPointerDown = (event: PointerEvent<HTMLButtonElement>) => {
    if (!event.isPrimary || event.button > 0) return
    draggedRef.current = false
    pressRef.current = {
      x: event.clientX,
      y: event.clientY,
      turning: event.pointerType !== 'touch' || performance.now() - turnedAt.current < ENGAGED_MS,
    }
    sceneRef.current?.grab()
  }

  const onPointerMove = (event: PointerEvent<HTMLButtonElement>) => {
    const press = pressRef.current
    if (!press || !event.isPrimary) return
    const dx = event.clientX - press.x
    const dy = event.clientY - press.y
    if (!draggedRef.current) {
      if (Math.hypot(dx, dy) < TAP_SLOP) return
      if (!press.turning && Math.abs(dy) > Math.abs(dx) * STEEP) {
        finish()
        return
      }
      draggedRef.current = true
      press.turning = true
      // از این‌جا به بعد بیرون رفتنِ ماوس از قاب هم چرخاندن را قطع نمی‌کند
      event.currentTarget.setPointerCapture?.(event.pointerId)
      setTurned(true)
    }
    press.x = event.clientX
    press.y = event.clientY
    sceneRef.current?.drag(dx, dy)
  }

  const handlers = {
    onPointerDown,
    onPointerMove,
    onPointerUp: finish,
    onPointerCancel: finish,
    // انگشت از اول خودکار روی خودِ بوم گرفته شده؛ رسیدنش به دکمه هم همین رویداد را از بوم می‌فرستد و پایانِ کشیدن نیست
    onLostPointerCapture: (event: PointerEvent<HTMLButtonElement>) => {
      if (event.target === event.currentTarget) finish()
    },
    onPointerLeave: () => {
      if (!draggedRef.current) finish()
    },
  }
  return { stageRef, draggedRef, turned, setTurned, handlers }
}
