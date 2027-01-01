/**
 * نقشه‌ی ساختمانِ ساکنا (متر)، بی هیچ وابستگی به three تا تست هم بخواندش.
 *
 * پلان یک شش‌ضلعیِ کشیده است: برجِ میانی و دو بال، عینِ سه ساختمانِ لوگو. نمای پشت قرینه‌ی روبه‌روست، پس هر دو همان شیشه‌ی
 * آسانسور، همان درِ ورودی و همان پنجره‌ها را دارند. مبدأ وسطِ ساختمان، z رو به بیننده.
 */

export const SLANT = (28 * Math.PI) / 180
export const GROUND = 5.2
export const FLOOR = 3.5
export const COLUMN = 2.3
export const PANE = { width: 1.56, height: 2.4, sill: 0.62, recess: 0.34 }
export const TOWER = { shaft: 2.5, half: 8.6, floors: 5, apex: 12 }
export const WING = { half: 14.7, floors: 3, apex: 11.5 }

export const topOf = (floors: number) => GROUND + floors * FLOOR

/** فاصله‌ی نمای شیب‌دار تا محورِ وسط در هر x */
export const frontAt = (apex: number, x: number) => apex - Math.abs(x) * Math.tan(SLANT)

export interface Face {
  id: string
  /** وسطِ پای نما */
  x: number
  z: number
  /** چرخشِ نما دورِ محورِ عمودی؛ صفر یعنی رو به بیننده */
  turn: number
  width: number
  columns: number
  column: number
  firstFloor: number
  lastFloor: number
  /** ویترین‌های همکف */
  shops: boolean
}

function slanted(id: string, apex: number, from: number, to: number, floors: number): Face[] {
  const middle = (from + to) / 2
  const width = (to - from) / Math.cos(SLANT)
  const face = (suffix: string, side: 1 | -1, back: boolean): Face => ({
    id: `${id}-${suffix}`,
    x: middle * side,
    z: frontAt(apex, middle) * (back ? -1 : 1),
    turn: back ? Math.PI - SLANT * side : SLANT * side,
    width,
    columns: 3,
    column: width / 3,
    firstFloor: 1,
    lastFloor: floors,
    shops: true,
  })
  return [
    face('front-left', -1, false),
    face('front-right', 1, false),
    face('back-left', -1, true),
    face('back-right', 1, true),
  ]
}

const sides = (side: 1 | -1): Face[] => {
  const name = side === 1 ? 'right' : 'left'
  const wing = frontAt(WING.apex, WING.half) * 2
  return [
    {
      id: `wing-${name}`,
      x: WING.half * side,
      z: 0,
      turn: (Math.PI / 2) * side,
      width: wing,
      columns: 3,
      column: wing / 3,
      firstFloor: 1,
      lastFloor: WING.floors,
      shops: true,
    },
    {
      // بالای بامِ بال، پهلوی برج پیداست
      id: `tower-${name}`,
      x: TOWER.half * side,
      z: 0,
      turn: (Math.PI / 2) * side,
      width: frontAt(TOWER.apex, TOWER.half) * 2,
      columns: 4,
      column: COLUMN,
      firstFloor: WING.floors + 1,
      lastFloor: TOWER.floors,
      shops: false,
    },
  ]
}

export const faces: readonly Face[] = [
  ...slanted('tower', TOWER.apex, TOWER.shaft, TOWER.half, TOWER.floors),
  ...slanted('wing', WING.apex, TOWER.half, WING.half, WING.floors),
  ...sides(-1),
  ...sides(1),
]

/** نقطه‌ی روی نما: `along` در راستای نما، `out` رو به بیرون */
export function onFace(face: Face, along: number, out: number): [number, number] {
  const cos = Math.cos(face.turn)
  const sin = Math.sin(face.turn)
  return [face.x + along * cos + out * sin, face.z - along * sin + out * cos]
}

export const columnOffset = (face: Face, index: number) =>
  (index - (face.columns - 1) / 2) * face.column

export interface Unit {
  /** شماره‌ی واحد از ۱ */
  unit: number
  face: string
  floor: number
  x: number
  y: number
  z: number
  turn: number
}

/** ترتیبِ شماره‌ها: طبقه به طبقه، و در هر طبقه نما به نما */
export const units: readonly Unit[] = Array.from({ length: TOWER.floors }, (_, i) => i + 1)
  .flatMap((floor) =>
    faces
      .filter((face) => floor >= face.firstFloor && floor <= face.lastFloor)
      .flatMap((face) =>
        Array.from({ length: face.columns }, (_, column) => {
          const [x, z] = onFace(face, columnOffset(face, column), -PANE.recess)
          const y = topOf(floor - 1) + PANE.sill + PANE.height / 2
          return { face: face.id, floor, x, y, z, turn: face.turn }
        }),
      ),
  )
  .map((place, index) => ({ unit: index + 1, ...place }))

/** چراغ‌هایی که از اول روشن‌اند؛ عکسِ پوستر هم با همین‌ها گرفته شده است (`scripts/render-hero-poster.mjs`) */
export const initiallyLit: ReadonlySet<number> = new Set(
  units.filter(({ unit }) => (unit * 7) % 10 < 4).map(({ unit }) => unit),
)
