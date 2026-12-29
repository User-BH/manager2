import { useEffect, useRef } from 'react'

/** هر ۱۸ پیکسل کشیدنِ انگشت یک گام */
const DRAG = 18

/**
 * غلتکِ ماوس و کشیدنِ انگشت روی یک عدد («جزئیات ۵»، بندِ ۵)؛ شنونده‌ها غیرِ passive اند تا خودِ صفحه هم‌زمان نچرخد.
 */
export function useTurn(move: (by: 1 | -1) => void) {
  const box = useRef<HTMLDivElement>(null)
  const turn = useRef(move)
  useEffect(() => {
    turn.current = move
  })
  useEffect(() => {
    const element = box.current
    if (!element) return
    let from = 0
    const wheel = (event: WheelEvent) => {
      event.preventDefault()
      turn.current(event.deltaY > 0 ? -1 : 1)
    }
    const start = (event: TouchEvent) => {
      from = event.touches[0].clientY
    }
    const drag = (event: TouchEvent) => {
      event.preventDefault()
      const moved = from - event.touches[0].clientY
      if (Math.abs(moved) < DRAG) return
      from = event.touches[0].clientY
      turn.current(moved > 0 ? 1 : -1)
    }
    element.addEventListener('wheel', wheel, { passive: false })
    element.addEventListener('touchstart', start, { passive: true })
    element.addEventListener('touchmove', drag, { passive: false })
    return () => {
      element.removeEventListener('wheel', wheel)
      element.removeEventListener('touchstart', start)
      element.removeEventListener('touchmove', drag)
    }
  }, [])

  return box
}
