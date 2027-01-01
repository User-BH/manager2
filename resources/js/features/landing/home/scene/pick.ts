import { PANE, units } from './layout'

/**
 * کدام پنجره زیرِ نقطه‌ی لمس است؟ ریاضیِ خالص و بی three، تا روی عکسِ پوستر (دستگاهِ بی WebGL) هم همین پاسخ را بدهد.
 */

type Triple = readonly [number, number, number]

export interface View {
  yaw: number
  pitch: number
  distance: number
  /** بلندیِ نقطه‌ای که دوربین نگاهش می‌کند */
  height: number
}

export interface Ray {
  origin: Triple
  direction: Triple
}

export const FOV = 40
/** زاویه‌ی پوستر و نمای آرام */
export const REST: View = { yaw: 0, pitch: 0.2, distance: 69, height: 12.3 }

/** `x` و `y` بین ۰ و ۱ از گوشه‌ی بالا‌چپِ قاب */
export function rayAt(view: View, x: number, y: number, aspect: number): Ray {
  const [sy, cy] = [Math.sin(view.yaw), Math.cos(view.yaw)]
  const [sp, cp] = [Math.sin(view.pitch), Math.cos(view.pitch)]
  const reach = Math.tan((FOV * Math.PI) / 360)
  const across = (2 * x - 1) * reach * aspect
  const up = (1 - 2 * y) * reach
  const direction = [
    -sy * cp + cy * across - sy * sp * up,
    -sp + cp * up,
    -cy * cp - sy * across - cy * sp * up,
  ]
  const length = Math.hypot(...direction)
  return {
    origin: [sy * cp * view.distance, view.height + sp * view.distance, cy * cp * view.distance],
    direction: [direction[0] / length, direction[1] / length, direction[2] / length],
  }
}

/** فقط خودِ پنجره؛ `slack` چند سانتی‌متر ارفاقِ دورِ قاب است (برای انگشت بیشتر)، نه «نزدیک‌ترین پنجره». `limit` فاصله‌ی اولین دیوار است */
export function paneUnder({ origin, direction }: Ray, slack: number, limit = Infinity) {
  let best: { unit: number; distance: number } | null = null
  let least = Infinity
  for (const item of units) {
    const sin = Math.sin(item.turn)
    const cos = Math.cos(item.turn)
    const toward = direction[0] * sin + direction[2] * cos
    if (toward > -0.06) continue
    const distance = ((item.x - origin[0]) * sin + (item.z - origin[2]) * cos) / toward
    if (distance <= 0 || distance > limit) continue
    const dx = origin[0] + direction[0] * distance - item.x
    const dz = origin[2] + direction[2] * distance - item.z
    const along = Math.abs(dx * cos - dz * sin)
    const high = Math.abs(origin[1] + direction[1] * distance - item.y)
    const outside = Math.max(along - PANE.width / 2, high - PANE.height / 2, 0)
    if (outside > slack || outside > least) continue
    if (outside === least && best && distance > best.distance) continue
    least = outside
    best = { unit: item.unit, distance }
  }
  return best
}
