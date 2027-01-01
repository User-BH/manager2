import { BoxGeometry, type BufferGeometry, ExtrudeGeometry, Path, Shape } from 'three'
import { mergeGeometries, toCreasedNormals } from 'three/addons/utils/BufferGeometryUtils.js'

/** «x y x y …» ← فهرستِ نقطه‌ها */
function points(source: string): [number, number][] {
  const values = source.split(' ').map(Number)
  return Array.from({ length: values.length / 2 }, (_, i) => [values[i * 2], values[i * 2 + 1]])
}

function outline<T extends Path>(path: T, source: string): T {
  points(source).forEach(([x, y], i) => (i === 0 ? path.moveTo(x, y) : path.lineTo(x, y)))
  path.closePath()
  return path
}

export function toShapes(groups: readonly (readonly string[])[]): Shape[] {
  return groups.map(([edge, ...holes]) => {
    const shape = outline(new Shape(), edge)
    shape.holes.push(...holes.map((hole) => outline(new Path(), hole)))
    return shape
  })
}

/** حجمِ لب‌پخ از یک شکلِ تخت؛ وسطِ ضخامتش روی صفر می‌نشیند */
export function extrude(shapes: Shape[], depth: number, bevel: number): BufferGeometry {
  const geometry = new ExtrudeGeometry(shapes, {
    depth,
    curveSegments: 1,
    bevelEnabled: bevel > 0,
    bevelThickness: bevel,
    bevelSize: bevel * 0.7,
    bevelOffset: -bevel * 0.7,
    bevelSegments: 2,
  })
  geometry.translate(0, 0, -depth / 2)
  return toCreasedNormals(geometry, 0.55)
}

/**
 * جعبه‌ها به تفکیکِ جنس جمع و در پایان یکی می‌شوند: کلِ نما چند فراخوانِ رسم می‌خواهد، نه صدها.
 * بافتِ هر وجه از جای واقعی‌اش در دنیا می‌آید، پس درزِ سنگ‌ها از روی ستون‌ها و بین جعبه‌ها پیوسته می‌گذرد.
 */
export class SolidSet<K extends string> {
  private readonly parts = new Map<K, BufferGeometry[]>()

  constructor(private readonly tile = 4) {}

  add(kind: K, geometry: BufferGeometry) {
    const list = this.parts.get(kind) ?? []
    list.push(geometry.index ? geometry.toNonIndexed() : geometry)
    this.parts.set(kind, list)
  }

  box(
    kind: K,
    [x, y, z]: readonly [number, number, number],
    [width, height, depth]: readonly [number, number, number],
    turn = 0,
    local: readonly [number, number, number] = [0, 0, 0],
  ) {
    const geometry = new BoxGeometry(width, height, depth)
    geometry.translate(...local)
    if (turn) geometry.rotateY(turn)
    geometry.translate(x, y, z)
    this.add(kind, geometry)
  }

  build(kind: K): BufferGeometry {
    const merged = mergeGeometries(
      (this.parts.get(kind) ?? []).map((part) => {
        const copy = part.clone()
        for (const name of Object.keys(copy.attributes)) {
          if (!['position', 'normal', 'uv'].includes(name)) copy.deleteAttribute(name)
        }
        copy.clearGroups()
        return copy
      }),
    )
    const { position, normal, uv } = merged.attributes
    for (let i = 0; i < position.count; i++) {
      const nx = normal.getX(i)
      const nz = normal.getZ(i)
      const flat = Math.abs(normal.getY(i)) > 0.6
      const u = flat ? position.getX(i) : position.getX(i) * nz - position.getZ(i) * nx
      const v = flat ? position.getZ(i) : position.getY(i)
      uv.setXY(i, u / this.tile, v / this.tile)
    }
    return merged
  }
}
