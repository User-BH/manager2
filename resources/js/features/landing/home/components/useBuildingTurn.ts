import { useEffect, useRef, useState } from 'react'
import type { PointerEvent, RefObject } from 'react'
import type { HeroScene } from '../scene/createHeroScene'

const HOLD_MS = 170
const TAP_SLOP = 7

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
  const [turned, setTurned] = useState(false)

  /*
   * انگشت: کشیدنِ افقی یا «نگه داشتن و کشیدن» به هر طرف ساختمان را می‌چرخاند؛ کشیدنِ سریعِ عمودی مثلِ همیشه صفحه را اسکرول
   * می‌کند. بی این قاعده، روی موبایل که ساختمان تمام‌عرض است کاربر در آن گیر می‌افتاد.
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
      else end()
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

  const onPointerDown = (event: PointerEvent<HTMLButtonElement>) => {
    if (!event.isPrimary || event.button > 0) return
    draggedRef.current = false
    pressRef.current = {
      x: event.clientX,
      y: event.clientY,
      turning: event.pointerType !== 'touch',
    }
  }

  const onPointerMove = (event: PointerEvent<HTMLButtonElement>) => {
    const press = pressRef.current
    if (!press || !event.isPrimary) return
    const dx = event.clientX - press.x
    const dy = event.clientY - press.y
    if (!draggedRef.current) {
      if (Math.hypot(dx, dy) < TAP_SLOP) return
      // انگشتی که از اول عمودی رفته صفحه را اسکرول می‌کند، نه ساختمان را
      if (!press.turning && Math.abs(dy) >= Math.abs(dx)) {
        pressRef.current = null
        return
      }
    }
    if (!draggedRef.current) {
      draggedRef.current = true
      press.turning = true
      event.currentTarget.setPointerCapture?.(event.pointerId)
      setTurned(true)
    }
    press.x = event.clientX
    press.y = event.clientY
    sceneRef.current?.drag(dx, dy)
  }

  const onPointerEnd = () => {
    if (pressRef.current && draggedRef.current) sceneRef.current?.release()
    pressRef.current = null
  }

  const handlers = {
    onPointerDown,
    onPointerMove,
    onPointerUp: onPointerEnd,
    onPointerCancel: onPointerEnd,
  }
  return { stageRef, draggedRef, turned, setTurned, handlers }
}
