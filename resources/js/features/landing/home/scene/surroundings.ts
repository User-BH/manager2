import {
  AdditiveBlending,
  BoxGeometry,
  CircleGeometry,
  Color,
  CylinderGeometry,
  Group,
  IcosahedronGeometry,
  InstancedMesh,
  Mesh,
  MeshBasicMaterial,
  MeshStandardMaterial,
  Object3D,
  PlaneGeometry,
  RingGeometry,
  type Texture,
} from 'three'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'
import { leafTexture, pavingTexture, seeded } from './textures'

const EDGE = 24
const ROAD = [18.6, 22.2] as const

/** درخت‌ها و بوته‌ها فقط در چهار مثلثِ خالیِ کنارِ نماها؛ جلوی درها باز است */
const TREES: readonly [number, number, number][] = [
  [7.4, 13.4, 1],
  [11.6, 11.2, 0.86],
  [15.3, 7.9, 1.05],
]

function treeGeometry(random: () => number) {
  const crowns = [
    [0, 3.5, 0, 1.35],
    [0.75, 3, 0.3, 0.95],
    [-0.7, 3.1, -0.25, 1],
    [0.1, 4.45, -0.1, 0.9],
  ].map(([x, y, z, radius]) => {
    const ball = new IcosahedronGeometry(radius, 4)
    const { position } = ball.attributes
    for (let i = 0; i < position.count; i++) {
      // برجستگی از جای خودِ رأس می‌آید تا رأس‌های مشترک از هم جدا نشوند
      const k =
        Math.sin(position.getX(i) * 9.1) * Math.cos(position.getY(i) * 7.7 + position.getZ(i) * 8.3)
      const s = 1 + k * 0.11
      position.setXYZ(i, position.getX(i) * s, position.getY(i) * s, position.getZ(i) * s)
    }
    // نرمالِ خودِ کره می‌ماند، پس تاج نرم سایه می‌خورد نه پله‌پله
    ball.rotateY(random() * 6)
    ball.translate(x, y, z)
    return ball
  })
  return mergeGeometries(crowns)
}

function createCar(color: string, glow: Texture) {
  const paint = new MeshStandardMaterial({ color, roughness: 0.3, metalness: 0.4 })
  const glass = new MeshStandardMaterial({ color: '#10202a', roughness: 0.15, metalness: 0.5 })
  const car = new Group()
  const box = (
    material: MeshStandardMaterial | MeshBasicMaterial,
    size: [number, number, number],
    at: [number, number, number],
  ) => {
    const mesh = new Mesh(new BoxGeometry(...size), material)
    mesh.position.set(...at)
    car.add(mesh)
  }
  box(paint, [1.5, 0.55, 3.5], [0, 0.55, 0])
  box(glass, [1.3, 0.5, 1.9], [0, 1.05, -0.15])
  box(paint, [1.24, 0.08, 1.6], [0, 1.33, -0.15])
  for (const x of [-0.62, 0.62])
    for (const z of [-1.05, 1.1]) box(glass, [0.3, 0.56, 0.62], [x, 0.3, z])
  const front = new MeshBasicMaterial({ color: '#fff4d6' })
  const rear = new MeshBasicMaterial({ color: '#ff3b2e' })
  for (const x of [-0.5, 0.5]) {
    box(front, [0.34, 0.16, 0.06], [x, 0.62, 1.76])
    box(rear, [0.34, 0.14, 0.06], [x, 0.64, -1.76])
  }
  const beam = new Mesh(
    new PlaneGeometry(3.4, 6.5),
    new MeshBasicMaterial({
      map: glow,
      color: '#ffe2ae',
      transparent: true,
      opacity: 0.6,
      blending: AdditiveBlending,
      depthWrite: false,
    }),
  )
  beam.rotation.x = -Math.PI / 2
  beam.position.set(0, 0.06, 4)
  car.add(beam)
  return car
}

export function createSurroundings(glow: Texture) {
  const group = new Group()
  const random = seeded(33)

  const paving = pavingTexture()
  paving.repeat.set(9, 9)
  const plaza = new Mesh(
    new CircleGeometry(ROAD[0], 96),
    new MeshStandardMaterial({ map: paving, roughness: 0.82 }),
  )
  const road = new Mesh(
    new RingGeometry(ROAD[0], ROAD[1], 96),
    new MeshStandardMaterial({ color: '#2b3038', roughness: 0.9 }),
  )
  const verge = new Mesh(
    new RingGeometry(ROAD[1], EDGE, 96),
    new MeshStandardMaterial({ color: '#36563a', roughness: 1 }),
  )
  for (const mesh of [plaza, road, verge]) {
    mesh.rotation.x = -Math.PI / 2
    mesh.receiveShadow = true
    group.add(mesh)
  }

  // بدنه‌ی سکو: لبه‌ی سنگی، خطِ نور و تنه‌ی تیره که رو به پایین باریک می‌شود
  const rim = new Mesh(
    new CylinderGeometry(EDGE, EDGE - 0.3, 0.9, 96, 1, true),
    new MeshStandardMaterial({ color: '#a89a8a', roughness: 0.8 }),
  )
  rim.position.y = -0.45
  const line = new Mesh(
    new CylinderGeometry(EDGE - 0.28, EDGE - 0.34, 0.16, 96, 1, true),
    new MeshBasicMaterial({ color: '#ffcf8b' }),
  )
  line.position.y = -0.98
  const hull = new Mesh(
    new CylinderGeometry(EDGE - 0.5, EDGE - 5, 2.6, 96),
    new MeshStandardMaterial({ color: '#123f3b', roughness: 0.6, metalness: 0.2 }),
  )
  hull.position.y = -2.35
  group.add(rim, line, hull)

  const marks = new InstancedMesh(
    new PlaneGeometry(0.14, 1.5),
    new MeshBasicMaterial({ color: '#c9c4b4' }),
    40,
  )
  const place = new Object3D()
  for (let i = 0; i < 40; i++) {
    const angle = (i / 40) * Math.PI * 2
    const radius = (ROAD[0] + ROAD[1]) / 2
    place.position.set(Math.sin(angle) * radius, 0.02, Math.cos(angle) * radius)
    place.rotation.set(-Math.PI / 2, 0, angle + Math.PI / 2)
    place.updateMatrix()
    marks.setMatrixAt(i, place.matrix)
  }
  group.add(marks)

  const leaves = leafTexture()
  leaves.repeat.set(4, 3)
  const spots: { x: number; z: number; s: number }[] = []
  for (const sx of [-1, 1])
    for (const sz of [-1, 1]) for (const [x, z, s] of TREES) spots.push({ x: x * sx, z: z * sz, s })
  for (let i = 0; i < 26; i++) {
    const angle = ((i + 0.5) / 26) * Math.PI * 2
    spots.push({ x: Math.sin(angle) * 23.1, z: Math.cos(angle) * 23.1, s: 0.42 + random() * 0.16 })
  }
  const crowns = new InstancedMesh(
    treeGeometry(random),
    new MeshStandardMaterial({ map: leaves, roughness: 1 }),
    spots.length,
  )
  const trunks = new InstancedMesh(
    new CylinderGeometry(0.1, 0.16, 2.6, 7),
    new MeshStandardMaterial({ color: '#4a3628', roughness: 1 }),
    spots.length,
  )
  const pools = new InstancedMesh(
    new PlaneGeometry(4.6, 4.6),
    new MeshBasicMaterial({
      map: glow,
      color: '#ff9f4f',
      transparent: true,
      opacity: 0.4,
      blending: AdditiveBlending,
      depthWrite: false,
    }),
    spots.length,
  )
  const leaf = new Color()
  spots.forEach(({ x, z, s }, i) => {
    place.rotation.set(0, random() * 6, 0)
    place.scale.setScalar(s)
    place.position.set(x, 0, z)
    place.updateMatrix()
    crowns.setMatrixAt(i, place.matrix)
    crowns.setColorAt(i, leaf.setHSL(0.33 + random() * 0.06, 0.42, 0.36 + random() * 0.1))
    place.position.y = 1.3 * s
    place.updateMatrix()
    trunks.setMatrixAt(i, place.matrix)
    place.position.y = 0.04
    place.rotation.set(-Math.PI / 2, 0, 0)
    place.updateMatrix()
    pools.setMatrixAt(i, place.matrix)
  })
  crowns.castShadow = true
  group.add(crowns, trunks, pools)

  // باغچه‌های پای نما
  const hedges = new InstancedMesh(
    new BoxGeometry(5.2, 0.75, 0.9),
    new MeshStandardMaterial({ map: leaves, color: '#5f9a63', roughness: 1 }),
    8,
  )
  let h = 0
  for (const sx of [-1, 1])
    for (const sz of [-1, 1])
      for (const [x, z] of [
        [8.2, 12],
        [13.6, 8.6],
      ]) {
        place.scale.setScalar(1)
        place.position.set(x * sx, 0.37, z * sz)
        place.rotation.set(0, 0.56 * sx * sz, 0)
        place.updateMatrix()
        hedges.setMatrixAt(h++, place.matrix)
      }
  hedges.castShadow = true
  group.add(hedges)

  const lanes = [
    { car: createCar('#e9e4da', glow), radius: 19.6, speed: 0.17, start: 0.5 },
    { car: createCar('#0f6e5c', glow), radius: 19.6, speed: 0.17, start: 3.4 },
    { car: createCar('#b9532f', glow), radius: 21.3, speed: -0.13, start: 5.2 },
  ]
  lanes.forEach(({ car }) => group.add(car))

  const update = (time: number) => {
    for (const { car, radius, speed, start } of lanes) {
      const angle = start + time * speed
      car.position.set(Math.sin(angle) * radius, 0, Math.cos(angle) * radius)
      car.rotation.y = angle + (speed > 0 ? Math.PI / 2 : -Math.PI / 2)
    }
  }
  update(0)
  return { group, update }
}
