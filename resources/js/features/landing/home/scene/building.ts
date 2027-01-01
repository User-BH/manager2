import {
  AdditiveBlending,
  BufferAttribute,
  BufferGeometry,
  CylinderGeometry,
  Group,
  Mesh,
  MeshBasicMaterial,
  MeshStandardMaterial,
  PlaneGeometry,
  Shape,
  type Texture,
} from 'three'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'
import {
  FLOOR,
  GROUND,
  PANE,
  SLANT,
  TOWER,
  WING,
  columnOffset,
  faces,
  frontAt,
  onFace,
  topOf,
  units,
  type Face,
} from './layout'
import { createPanes, glassMaterial, type Pane } from './materials'
import { WORDMARK } from './shapes'
import { SolidSet, extrude, toShapes } from './solids'
import { stoneTexture } from './textures'

type Kind = 'stone' | 'green' | 'dark' | 'roof' | 'brass' | 'plant' | 'light'
type Solids = SolidSet<Kind>
type Point = [number, number]

const DEPTH = 0.5
const TOWER_TOP = topOf(TOWER.floors)
const WING_TOP = topOf(WING.floors)
const SHAFT_TOP = TOWER_TOP + 2.1
const SHAFT_Z = frontAt(TOWER.apex, TOWER.shaft)

/** منشورِ عمودی از چندضلعیِ پلان */
function prism(points: readonly Point[], from: number, to: number) {
  const shape = new Shape()
  points.forEach(([x, z], i) => (i === 0 ? shape.moveTo(x, -z) : shape.lineTo(x, -z)))
  shape.closePath()
  const geometry = extrude([shape], to - from, 0)
  geometry.rotateX(-Math.PI / 2)
  geometry.translate(0, (from + to) / 2, 0)
  return geometry
}

const mirrored = (points: readonly Point[]): Point[] => [
  ...points,
  ...[...points].reverse().map(([x, z]): Point => [x, -z]),
]

/** پیرامونِ برج؛ `inset` منفی یعنی بیرون‌زدگی (قرنیز) */
function towerPlan(inset: number, recess: number): Point[] {
  const apex = TOWER.apex - inset / Math.cos(SLANT)
  const half = TOWER.half - inset
  const shaft = TOWER.shaft
  const notch: Point[] = recess
    ? [
        [-shaft, SHAFT_Z - recess],
        [shaft, SHAFT_Z - recess],
      ]
    : []
  return mirrored([
    [-half, frontAt(apex, half)],
    [-shaft, frontAt(apex, shaft)],
    ...notch,
    [shaft, frontAt(apex, shaft)],
    [half, frontAt(apex, half)],
  ])
}

function wingPlan(inset: number, side: 1 | -1): Point[] {
  const apex = WING.apex - inset * 1.13
  const outer = WING.half - inset
  const inner = TOWER.half - 0.1
  const front: Point[] = [
    [inner, frontAt(apex, inner)],
    [outer, frontAt(apex, outer)],
  ]
  return mirrored(front).map(([x, z]): Point => [x * side, z])
}

function addFace(solids: Solids, face: Face, panes: Pane[]) {
  const box = (
    kind: Kind,
    along: number,
    y: number,
    out: number,
    w: number,
    h: number,
    d: number,
  ) => {
    const [x, z] = onFace(face, along, out)
    solids.box(kind, [x, y, z], [w, h, d], face.turn)
  }
  const bottom = face.shops ? 0 : topOf(face.firstFloor - 1)
  const top = topOf(face.lastFloor)
  const pane = (
    along: number,
    y: number,
    width: number,
    height: number,
    lit: number,
    shop: boolean,
  ) => {
    const [x, z] = onFace(face, along, -PANE.recess)
    panes.push({ x, y, z, turn: face.turn, width, height, lit, shop })
  }

  // ستون‌های سنگیِ سراسری
  const pier = face.column - PANE.width
  const inner = (face.columns * face.column) / 2
  for (let i = 1; i < face.columns; i++) {
    const along = columnOffset(face, i) - face.column / 2
    box('stone', along, (bottom + top) / 2, -DEPTH / 2, pier, top - bottom, DEPTH)
  }
  const edge = face.width / 2 - inner + pier / 2
  for (const side of [-1, 1]) {
    const along = side * (face.width / 2 - edge / 2)
    box('stone', along, (bottom + top) / 2, -DEPTH / 2, edge, top - bottom, DEPTH)
  }

  for (let column = 0; column < face.columns; column++) {
    const along = columnOffset(face, column)
    for (let floor = face.firstFloor; floor <= face.lastFloor; floor++) {
      const base = topOf(floor - 1)
      const middle = base + PANE.sill + PANE.height / 2
      const above = FLOOR - PANE.sill - PANE.height
      box('stone', along, base + PANE.sill / 2, -0.31, PANE.width, PANE.sill, 0.38)
      box('stone', along, base + FLOOR - above / 2, -0.31, PANE.width, above, 0.38)
      box('stone', along, base + PANE.sill, -0.08, PANE.width + 0.16, 0.1, 0.36)
      // قابِ سبزِ پنجره و دو وادار
      for (const side of [-1, 1]) {
        box(
          'green',
          along + side * (PANE.width / 2 - 0.045),
          middle,
          -0.27,
          0.09,
          PANE.height,
          0.14,
        )
        box(
          'green',
          along,
          middle + side * (PANE.height / 2 - 0.045),
          -0.27,
          PANE.width,
          0.09,
          0.14,
        )
      }
      box('green', along + PANE.width * 0.16, middle, -0.28, 0.06, PANE.height, 0.1)
      box(
        'green',
        along + PANE.width * 0.33,
        middle - PANE.height * 0.18,
        -0.28,
        PANE.width * 0.34,
        0.05,
        0.1,
      )
    }

    if (face.shops) {
      const width = face.column - 0.62
      pane(along, 2.1, width, 3.5, 1, true)
      box('green', along, 4.25, -0.2, width + 0.2, 0.8, 0.24)
      box('dark', along, 0.17, -0.2, width + 0.2, 0.34, 0.26)
      for (const side of [-1, 1])
        box('green', along + (side * width) / 2, 2.1, -0.24, 0.1, 3.5, 0.16)
      box('green', along, 2.1, -0.27, 0.07, 3.5, 0.1)
      box('green', along, 3.05, -0.27, width, 0.06, 0.1)
    }
  }

  // نوارِ بالای ویترین‌ها و زیرِ طبقه‌ی آخر
  if (face.shops) {
    box('stone', 0, GROUND - 0.3, -0.12, face.width, 0.62, 0.5)
    box('green', 0, GROUND + 0.06, -0.02, face.width + 0.1, 0.14, 0.5)
  }
  box('green', 0, topOf(face.lastFloor - 1) + 0.08, -0.08, face.width, 0.18, 0.32)
}

/** کنجِ بیرونیِ دو نما، تا درزِ بینشان پر شود */
function corner(
  solids: Solids,
  x: number,
  z: number,
  a: Point,
  b: Point,
  from: number,
  to: number,
) {
  const reach = 0.52
  const unit = ([px, pz]: Point): Point => {
    const length = Math.hypot(px - x, pz - z)
    return [((px - x) / length) * reach, ((pz - z) / length) * reach]
  }
  const u = unit(a)
  const v = unit(b)
  solids.add(
    'stone',
    prism(
      [
        [x, z],
        [x + u[0], z + u[1]],
        [x + u[0] + v[0], z + u[1] + v[1]],
        [x + v[0], z + v[1]],
      ],
      from,
      to,
    ),
  )
}

function addCorners(solids: Solids) {
  for (const sx of [-1, 1] as const) {
    for (const sz of [-1, 1] as const) {
      const tower: Point = [TOWER.half * sx, frontAt(TOWER.apex, TOWER.half) * sz]
      corner(solids, ...tower, [TOWER.shaft * sx, SHAFT_Z * sz], [tower[0], 0], 0, TOWER_TOP)
      const wing: Point = [WING.half * sx, frontAt(WING.apex, WING.half) * sz]
      corner(
        solids,
        ...wing,
        [TOWER.half * sx, frontAt(WING.apex, TOWER.half) * sz],
        [wing[0], 0],
        0,
        WING_TOP,
      )
    }
  }
}

/** جان‌پناهِ توخالی: دیواره‌ی دورِ بام با کلاهکِ سبز */
function parapet(solids: Solids, plan: (inset: number) => Point[], top: number, height: number) {
  const ring = (kind: Kind, out: number, inside: number, from: number, to: number) => {
    const shape = new Shape()
    const edge = plan(out)
    edge.forEach(([x, z], i) => (i === 0 ? shape.moveTo(x, -z) : shape.lineTo(x, -z)))
    shape.closePath()
    const hole = new Shape()
    plan(inside).forEach(([x, z], i) => (i === 0 ? hole.moveTo(x, -z) : hole.lineTo(x, -z)))
    hole.closePath()
    shape.holes.push(hole)
    const geometry = extrude([shape], to - from, 0)
    geometry.rotateX(-Math.PI / 2)
    geometry.translate(0, (from + to) / 2, 0)
    solids.add(kind, geometry)
  }
  ring('green', -0.34, 0.5, top - 0.12, top + 0.16)
  ring('stone', 0, 0.42, top + 0.16, top + height)
  ring('green', -0.2, 0.55, top + height, top + height + 0.2)
}

/** شیشه‌ی آسانسور و درِ ورودی؛ یک بار برای روبه‌رو، یک بار برای پشت */
function addEntrance(solids: Solids, back: boolean, panes: Pane[]) {
  const s = back ? -1 : 1
  const turn = back ? Math.PI : 0
  const box = (kind: Kind, x: number, y: number, z: number, w: number, h: number, d: number) =>
    solids.box(kind, [x * s, y, z * s], [w, h, d], turn)
  const half = TOWER.shaft

  // قابِ سبزِ شیشه‌ی آسانسور
  for (const side of [-1, 1]) {
    box(
      'green',
      side * (half - 0.12),
      (GROUND + SHAFT_TOP) / 2,
      SHAFT_Z - 0.05,
      0.3,
      SHAFT_TOP - GROUND,
      0.42,
    )
    box('green', side * 0.82, (GROUND + SHAFT_TOP) / 2, SHAFT_Z, 0.1, SHAFT_TOP - GROUND, 0.16)
  }
  for (let floor = 0; floor <= TOWER.floors; floor++)
    box('green', 0, topOf(floor) + 0.02, SHAFT_Z, half * 2, 0.22, 0.24)
  box('green', 0, SHAFT_TOP, SHAFT_Z - 1.1, half * 2 + 0.5, 0.26, 2.9)
  box('dark', 0, (GROUND + SHAFT_TOP) / 2, SHAFT_Z - 2.05, half * 2, SHAFT_TOP - GROUND, 0.1)
  // خطِ نورِ پاگردِ هر طبقه
  for (let floor = 1; floor <= TOWER.floors; floor++)
    box('light', 0, topOf(floor) - 0.2, SHAFT_Z - 1.95, half * 2 - 0.6, 0.07, 0.08)
  for (const side of [-1, 1]) box('stone', side * half, TOWER_TOP + 0.9, SHAFT_Z - 1.3, 0.3, 2.2, 2)

  // درِ دو لنگه، پله و سایه‌بان
  const doorZ = SHAFT_Z - 0.55
  panes.push({ x: 0, y: 2.25, z: doorZ * s, turn, width: 3.9, height: 3.7, lit: 1, shop: true })
  for (const side of [-1, 1]) {
    box('stone', side * (half - 0.22), GROUND / 2, SHAFT_Z - 0.35, 0.66, GROUND, 1)
    box('green', side * 1.9, 2.25, doorZ + 0.1, 0.16, 3.7, 0.2)
    box('green', side * 1.06, 2.05, doorZ + 0.1, 0.09, 3.3, 0.14)
    box('green', side * 0.05, 1.75, doorZ + 0.1, 0.07, 2.7, 0.14)
    box('brass', side * 0.17, 1.7, doorZ + 0.24, 0.055, 1.25, 0.07)
    box('dark', side * 3.9, 2.15, SHAFT_Z + 2.9, 0.2, 4.3, 0.2)
    box('light', side * 3.9, 0.12, SHAFT_Z + 2.9, 0.42, 0.14, 0.42)
  }
  box('green', 0, 3.16, doorZ + 0.1, 3.8, 0.11, 0.18)
  box('green', 0, 4.32, doorZ + 0.1, 4.3, 0.5, 0.3)
  box('roof', 0, 0.12, SHAFT_Z + 1.3, 7.6, 0.24, 4.6)
  box('roof', 0, 0.3, SHAFT_Z + 0.6, 6.4, 0.16, 2.9)
  box('green', 0, 4.62, SHAFT_Z + 1.45, 9.2, 0.44, 3.7)
  box('brass', 0, 4.87, SHAFT_Z + 1.5, 9.3, 0.07, 3.8)
  box('light', 0, 4.375, SHAFT_Z + 1.5, 8.2, 0.05, 2.9)
}

function addRoofs(solids: Solids) {
  solids.add('roof', prism(towerPlan(0.3, 2.1), TOWER_TOP - 0.05, TOWER_TOP + 0.12))
  parapet(solids, (inset) => towerPlan(inset, 0), TOWER_TOP, 0.95)
  for (const side of [1, -1] as const) {
    solids.add('roof', prism(wingPlan(0.3, side), WING_TOP - 0.05, WING_TOP + 0.12))
    parapet(solids, (inset) => wingPlan(inset, side), WING_TOP, 0.85)
    // بامِ سبز و پنل خورشیدی
    for (const z of [-1, 1]) {
      solids.box('dark', [side * 12, WING_TOP + 0.35, z * 3.1], [3.4, 0.5, 1.5])
      solids.box('plant', [side * 12, WING_TOP + 0.78, z * 3.1], [3.1, 0.5, 1.2])
      solids.box('light', [side * 12, WING_TOP + 0.16, z * 2.26], [3.3, 0.07, 0.07])
    }
    for (const z of [-0.9, 0.9])
      solids.box('dark', [side * 11.9, WING_TOP + 0.62, z], [3.6, 0.1, 1.3])
    for (const z of [-4.9, 4.9]) {
      solids.box('dark', [side * 6.4, TOWER_TOP + 0.4, z], [2.6, 0.6, 1.1])
      solids.box('plant', [side * 6.4, TOWER_TOP + 0.85, z], [2.3, 0.5, 0.85])
    }
  }
  // پایه‌ی گردِ لوگوی شیشه‌ای
  const disc = (kind: Kind, radius: number, y: number, height: number) => {
    const geometry = new CylinderGeometry(radius, radius, height, 48)
    geometry.translate(0, y, 0)
    solids.add(kind, geometry)
  }
  disc('dark', 4.6, TOWER_TOP + 0.35, 0.5)
  disc('light', 4.35, TOWER_TOP + 0.66, 0.1)
  disc('green', 4.1, TOWER_TOP + 0.9, 0.42)
}

/** نورِ گرمِ پای ستون‌ها: لکه‌های کشیده‌ی افزودنی، بی هیچ چراغِ واقعی */
function wallWash(glow: Texture) {
  const parts: BufferGeometry[] = []
  for (const face of faces) {
    if (!face.shops) continue
    for (let i = 0; i <= face.columns; i++) {
      const along = columnOffset(face, i) - face.column / 2
      const limit = face.width / 2 - 0.35
      const [x, z] = onFace(face, Math.max(-limit, Math.min(limit, along)), 0.04)
      for (const [y, height] of [
        [GROUND + 0.6, 5.4],
        [1.4, 5],
      ]) {
        const plane = new PlaneGeometry(1.5, height)
        plane.rotateY(face.turn)
        plane.translate(x, y + 0.6, z)
        parts.push(plane)
      }
    }
  }
  return new Mesh(
    mergeGeometries(parts),
    new MeshBasicMaterial({
      map: glow,
      color: '#ff9d4d',
      transparent: true,
      opacity: 0.34,
      blending: AdditiveBlending,
      depthWrite: false,
    }),
  )
}

/** «ساکنا» روی سایه‌بان: رویه‌ی روشن، بدنه‌ی برنجیِ ضخیم و هاله‌ی پشت */
function nameSign(glow: Texture) {
  const width = 8.2
  const scale = width / 100
  const letters = extrude(toShapes(WORDMARK), 6, 0.7)
  const sign = new Mesh(letters, [
    new MeshStandardMaterial({
      color: '#fff6e0',
      emissive: '#ffe3ae',
      emissiveIntensity: 0.95,
      roughness: 0.4,
    }),
    new MeshStandardMaterial({
      color: '#c08a3e',
      emissive: '#8a5412',
      emissiveIntensity: 0.4,
      metalness: 0.55,
      roughness: 0.34,
    }),
  ])
  sign.scale.setScalar(scale)
  sign.castShadow = true
  const halo = new Mesh(
    new PlaneGeometry(width * 1.55, 6.4),
    new MeshBasicMaterial({
      map: glow,
      color: '#ffb35c',
      transparent: true,
      opacity: 0.55,
      blending: AdditiveBlending,
      depthWrite: false,
    }),
  )
  halo.position.set(0, 1.3, -0.7)
  const group = new Group()
  group.add(halo, sign)
  return group
}

export function createBuilding(glow: Texture) {
  const group = new Group()
  const solids: Solids = new SolidSet(4.4)
  const panes: Pane[] = units.map((unit) => ({
    x: unit.x,
    y: unit.y,
    z: unit.z,
    turn: unit.turn,
    width: PANE.width,
    height: PANE.height,
    lit: 0,
    shop: false,
  }))

  solids.add('dark', prism(towerPlan(DEPTH - 0.04, 2.1), 0, TOWER_TOP))
  for (const side of [1, -1] as const)
    solids.add('dark', prism(wingPlan(DEPTH - 0.04, side), 0, WING_TOP))
  faces.forEach((face) => addFace(solids, face, panes))
  addCorners(solids)
  addEntrance(solids, false, panes)
  addEntrance(solids, true, panes)
  addRoofs(solids)

  const materials: Record<Kind, MeshStandardMaterial> = {
    stone: new MeshStandardMaterial({ map: stoneTexture(), roughness: 0.86 }),
    green: new MeshStandardMaterial({ color: '#0d4a41', roughness: 0.42, metalness: 0.25 }),
    dark: new MeshStandardMaterial({ color: '#1b2a30', roughness: 0.7 }),
    roof: new MeshStandardMaterial({ color: '#8f857c', roughness: 0.95 }),
    brass: new MeshStandardMaterial({
      color: '#c99a52',
      roughness: 0.32,
      metalness: 0.6,
      emissive: '#5a3408',
      emissiveIntensity: 0.5,
    }),
    plant: new MeshStandardMaterial({ color: '#2f5b38', roughness: 1 }),
    light: new MeshStandardMaterial({
      color: '#ffdca0',
      emissive: '#ffc978',
      emissiveIntensity: 1.5,
    }),
  }
  for (const kind of Object.keys(materials) as Kind[]) {
    const mesh = new Mesh(solids.build(kind), materials[kind])
    mesh.castShadow = kind !== 'light'
    mesh.receiveShadow = true
    group.add(mesh)
  }

  const rooms = createPanes(panes)
  group.add(rooms.mesh, wallWash(glow))

  // شیشه و کابینِ آسانسورِ هر دو طرف
  const shaftGlass = glassMaterial({
    color: '#3a6f92',
    opacity: 0.24,
    edge: 0.55,
    glow: 0.1,
    reach: 40,
  })
  const cabinMaterial = new MeshBasicMaterial({
    color: '#ffc983',
    transparent: true,
    toneMapped: false,
  })
  const cabins = [1, -1].map((side) => {
    const glass = new Mesh(new PlaneGeometry(TOWER.shaft * 2, SHAFT_TOP - GROUND), shaftGlass)
    glass.position.set(0, (SHAFT_TOP + GROUND) / 2, (SHAFT_Z + 0.02) * side)
    glass.rotation.y = side === 1 ? 0 : Math.PI
    glass.renderOrder = 3
    const cabin = new Group()
    const body = new Mesh(solidsOfCabin(), cabinMaterial)
    const halo = new Mesh(
      new PlaneGeometry(7, 7),
      new MeshBasicMaterial({
        map: glow,
        color: '#ffb45e',
        transparent: true,
        opacity: 0.3,
        blending: AdditiveBlending,
        depthWrite: false,
      }),
    )
    halo.position.z = 0.75 * side
    halo.rotation.y = side === 1 ? 0 : Math.PI
    // پس از شیشه کشیده می‌شود تا آبیِ شیشه نورِ گرمش را سبز نکند
    body.renderOrder = 4
    halo.renderOrder = 5
    cabin.add(body, halo)
    cabin.position.set(0, topOf(1) + 1.5, (SHAFT_Z - 1.05) * side)
    group.add(glass, cabin)
    return cabin
  })

  for (const side of [1, -1]) {
    const sign = nameSign(glow)
    sign.position.set(0, 4.94, (SHAFT_Z + 2.85) * side)
    sign.rotation.y = side === 1 ? 0 : Math.PI
    group.add(sign)
  }

  return {
    group,
    rooms,
    cabins,
    roofY: TOWER_TOP + 1.1,
    cabinRange: [topOf(1) + 1.5, topOf(4) + 1.5] as const,
  }
}

/** کابین: رویه‌ی روشن با چند نوارِ تیره، تا روی شیشه یک تکه نور نباشد */
function solidsOfCabin() {
  const parts = [-1.1, 0, 1.1].map((x) => {
    const plane = new SolidSet<'a'>()
    plane.box('a', [x, 0, 0], [1, 2.5, 1.1])
    return plane.build('a')
  })
  const geometry = mergeGeometries(parts)
  geometry.setAttribute(
    'uv',
    new BufferAttribute(new Float32Array(geometry.attributes.position.count * 2), 2),
  )
  return geometry
}
