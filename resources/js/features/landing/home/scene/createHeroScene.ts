import {
  ACESFilmicToneMapping,
  AdditiveBlending,
  DirectionalLight,
  HemisphereLight,
  Mesh,
  PCFShadowMap,
  PerspectiveCamera,
  PlaneGeometry,
  PointLight,
  Scene,
  ShaderMaterial,
  Vector3,
  WebGLRenderer,
} from 'three'
import { createBuilding } from './building'
import { PANE, units, type Unit } from './layout'
import { createLogo } from './logo'
import { skyMaterial } from './materials'
import { createSurroundings } from './surroundings'
import { glowTexture } from './textures'

export interface HeroScene {
  /** چراغِ واحدهای داده‌شده روشن و بقیه به حالتِ عکسِ اول برمی‌گردد */
  light: (lit: ReadonlySet<number> | 'all') => void
  select: (unit: number | null) => void
  cabin: (up: boolean) => void
  sweep: () => void
  /** معرفی: یک دورِ کامل از همان زاویه‌ی پوستر، تا سه‌بعدی بودنش گفته شود */
  intro: () => void
  /** چرخاندن با کشیدن؛ پیکسل */
  drag: (dx: number, dy: number) => void
  release: () => void
  /** رساندنِ دوربین به روبه‌روی یک واحد (صفحه‌کلید) */
  face: (unit: number) => void
  spin: (on: boolean) => void
  /** نزدیک‌ترین پنجره‌ی رو به بیننده؛ مختصات بین ۰ و ۱ از گوشه‌ی بالا‌چپ */
  pick: (x: number, y: number) => number
  resize: () => void
  run: (active: boolean) => void
  dispose: () => void
}

export interface HeroSceneOptions {
  canvas: HTMLCanvasElement
  /** از پیش ساخته‌شده؛ اگر three خودش بسازد و نشود، در کنسول خطا می‌نویسد */
  context: WebGL2RenderingContext
  reduced: boolean
  /** واحدهایی که از همان اول روشن‌اند، عینِ عکسِ پوستر */
  initiallyLit: ReadonlySet<number>
  onReady: () => void
  /** دستگاه حتی با کمترین وضوح هم نمی‌کشد */
  onTooSlow?: () => void
}

const DISTANCE = 69
const FOV = 40
const REST_PITCH = 0.2
const PITCH = [0.03, 1.12] as const
const SPIN_SPEED = 0.13
export const INTRO_SECONDS = 4.6

const ease = (value: number, target: number, rate: number, dt: number) =>
  target + (value - target) * Math.exp(-rate * dt)
const clamp = (value: number, [min, max]: readonly [number, number]) =>
  Math.min(max, Math.max(min, value))

function createRing() {
  const width = PANE.width + 3
  const height = PANE.height + 3
  const material = new ShaderMaterial({
    transparent: true,
    depthWrite: false,
    blending: AdditiveBlending,
    uniforms: { uAge: { value: 9 } },
    vertexShader: /* glsl */ `
      varying vec2 vP;
      void main() {
        vP = position.xy;
        gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uAge;
      varying vec2 vP;
      void main() {
        vec2 q = abs(vP) - vec2(${(PANE.width / 2).toFixed(2)}, ${(PANE.height / 2).toFixed(2)});
        float d = length(max(q, 0.0)) + min(max(q.x, q.y), 0.0);
        float line = smoothstep(0.13, 0.05, abs(d - 0.04));
        float halo = exp(-max(d, 0.0) * 3.2) * step(0.0, d) * 0.55;
        float wave = smoothstep(0.16, 0.0, abs(d - uAge * 1.5)) * max(0.0, 1.0 - uAge * 1.1);
        float strength = smoothstep(0.0, 0.18, uAge) * (0.78 + 0.22 * sin(uAge * 4.0));
        float a = (line + halo) * strength + wave * 0.7 + step(d, 0.0) * 0.1;
        gl_FragColor = vec4(vec3(1.0, 0.82, 0.48) * a, a);
        #include <colorspace_fragment>
      }
    `,
  })
  const ring = new Mesh(new PlaneGeometry(width, height), material)
  ring.visible = false
  ring.renderOrder = 4
  return { ring, age: material.uniforms.uAge }
}

export function createHeroScene({
  canvas,
  context,
  reduced,
  initiallyLit,
  onReady,
  onTooSlow,
}: HeroSceneOptions): HeroScene {
  const renderer = new WebGLRenderer({
    canvas,
    context,
  })
  renderer.toneMapping = ACESFilmicToneMapping
  renderer.toneMappingExposure = 1.12
  renderer.shadowMap.enabled = true
  renderer.shadowMap.type = PCFShadowMap

  const scene = new Scene()
  const camera = new PerspectiveCamera(FOV, 19 / 17, 4, 260)
  const target = new Vector3(0, 12.3, 0)

  const sky = skyMaterial()
  const backdrop = new Mesh(new PlaneGeometry(2, 2), sky)
  backdrop.frustumCulled = false
  backdrop.renderOrder = -10
  scene.add(backdrop)

  const sun = new DirectionalLight('#ffd2a6', 1.85)
  sun.position.set(34, 26, 38)
  sun.castShadow = true
  sun.shadow.mapSize.set(2048, 2048)
  sun.shadow.normalBias = 0.06
  sun.shadow.bias = -0.0006
  Object.assign(sun.shadow.camera, {
    left: -30,
    right: 30,
    top: 32,
    bottom: -22,
    near: 5,
    far: 120,
  })
  const fill = new DirectionalLight('#b9a8cc', 1.05)
  fill.position.set(-36, 22, -34)
  scene.add(sun, fill, new HemisphereLight('#8a9cd4', '#5c4a3c', 1.1))
  for (const side of [1, -1]) {
    const lamp = new PointLight('#ffb365', 130, 17, 1.8)
    lamp.position.set(0, 3.6, 14.6 * side)
    scene.add(lamp)
  }

  const glow = glowTexture()
  const building = createBuilding(glow)
  const surroundings = createSurroundings(glow)
  scene.add(building.group, surroundings.group)

  const roofLogo = createLogo({
    height: 11.2,
    depth: 44,
    ribbon: ['#1fc79c', 0.62, 0.9],
    towers: ['#dffff4', 0.72, 0.95],
    glow: 0.62,
  })
  roofLogo.group.position.y = building.roofY + 5.62
  roofLogo.group.traverse((item) => {
    item.renderOrder = 2
  })
  const farLogo = createLogo({
    height: 63,
    depth: 62,
    ribbon: ['#2aa88c', 0.26, 0.42],
    towers: ['#4fb5a6', 0.12, 0.24],
    glow: 0.3,
    haze: 0.3,
  })
  farLogo.group.traverse((item) => {
    item.renderOrder = -5
  })
  scene.add(roofLogo.group, farLogo.group)

  const { ring, age } = createRing()
  scene.add(ring)

  // ─── حالت ───────────────────────────────────────────────────────────
  const lit = building.rooms.lit
  const goal = Float32Array.from(lit.array as Float32Array)
  const delay = new Float32Array(units.length)
  units.forEach(({ unit }, i) => {
    goal[i] = Number(initiallyLit.has(unit))
    lit.setX(i, goal[i])
  })

  let yaw = 0
  let pitch = REST_PITCH
  let yawGoal = 0
  let pitchGoal = REST_PITCH
  let velocity = 0
  let held = false
  let spinning = false
  let spin = 0
  let idle = 0
  let farYaw = yaw
  let roofYaw = yaw
  let time = 0
  let cabinUp = false
  let cabinTime = 0
  let sweepAt = -10
  let settle = 7
  let introAt: number | null = null
  let frame = 0
  let last = 0
  let slow = 0
  let counted = 0
  let disposed = false
  let ready = false
  let ratio = Math.min(window.devicePixelRatio || 1, 2)

  const place = () => {
    camera.position.set(
      target.x + Math.sin(yaw) * Math.cos(pitch) * DISTANCE,
      target.y + Math.sin(pitch) * DISTANCE,
      target.z + Math.cos(yaw) * Math.cos(pitch) * DISTANCE,
    )
    camera.lookAt(target)
    camera.updateMatrixWorld()

    // لوگوی دور همیشه پشتِ ساختمان است ولی با تأخیر دنبالِ نگاه می‌آید: فاصله‌اش در چرخش حس می‌شود
    const back = 46
    const lean = pitch * 0.9
    farLogo.group.position.set(
      -Math.sin(farYaw) * back * Math.cos(lean),
      target.y - Math.sin(lean) * back + 3.5,
      -Math.cos(farYaw) * back * Math.cos(lean),
    )
    farLogo.group.rotation.set(-lean, farYaw - 0.42 + Math.sin(time * 0.32) * 0.07, 0, 'YXZ')
    roofLogo.group.rotation.y = roofYaw - 0.36 + Math.sin(time * 0.5) * 0.16
    sky.uniforms.uYaw.value = yaw
    sky.uniforms.uLift.value = -(pitch - REST_PITCH)
  }

  const step = (dt: number) => {
    time += dt
    sky.uniforms.uTime.value = time
    settle = Math.min(settle + dt * 1.1, 9)

    if (!held) {
      yawGoal += velocity * dt
      velocity *= Math.exp(-2.6 * dt)
      idle += dt
      const wanted = spinning && !reduced && idle > 2.5 ? SPIN_SPEED : 0
      spin = ease(spin, wanted, 1.2, dt)
      yawGoal += spin * dt
      if (spinning && idle > 6) pitchGoal = ease(pitchGoal, REST_PITCH, 0.6, dt)
    }
    if (introAt !== null) {
      introAt = Math.min(introAt + dt / INTRO_SECONDS, 1)
      const t = introAt * introAt * introAt * (introAt * (introAt * 6 - 15) + 10)
      yawGoal = t * Math.PI * 2
      yaw = yawGoal
      pitchGoal = REST_PITCH + Math.sin(introAt * Math.PI) * 0.22
      if (introAt === 1) introAt = null
    }
    yaw = ease(yaw, yawGoal, held ? 16 : settle, dt)
    pitch = ease(pitch, pitchGoal, held ? 16 : settle, dt)
    // عقب‌ماندنِ لوگوها سقف دارد: لوگوی دور از پشتِ ساختمان بیرون نمی‌زند و لوگوی بام هیچ‌وقت از لبه دیده نمی‌شود
    farYaw = clamp(ease(farYaw, yaw, 1.5, dt), [yaw - 0.34, yaw + 0.34])
    roofYaw = clamp(ease(roofYaw, yaw, 2.4, dt), [yaw - 0.45, yaw + 0.45])

    let changed = false
    for (let i = 0; i < units.length; i++) {
      if (delay[i] > 0) {
        delay[i] -= dt
        continue
      }
      const now = lit.getX(i)
      if (Math.abs(now - goal[i]) < 0.004) continue
      lit.setX(i, ease(now, goal[i], 4.2, dt))
      changed = true
    }
    if (changed) lit.needsUpdate = true

    cabinTime += dt
    const [low, high] = building.cabinRange
    const wave = cabinUp ? (1 - Math.cos(Math.min(cabinTime * 0.42, 1) * Math.PI)) / 2 : 0
    const roam =
      cabinUp && cabinTime > 5 && !reduced ? (1 - Math.cos((cabinTime - 5) * 0.34)) / 2 : 0
    building.cabins[0].position.y = low + (high - low) * (wave - roam)
    building.cabins[1].position.y = low + (high - low) * (1 - wave + roam)

    const since = time - sweepAt
    roofLogo.sweep(-1.6 + since * 1.5)
    farLogo.sweep(-1.6 + since * 1.15)
    if (!reduced && since > 9) sweepAt = time
    age.value += dt
    if (!reduced) surroundings.update(time)
  }

  const draw = () => {
    place()
    renderer.render(scene, camera)
  }

  /** گوشیِ ضعیف: به‌جای پرشِ تصویر، وضوح یک پله پایین می‌آید؛ اگر باز هم نکشد عکس جایش را می‌گیرد */
  const watchSpeed = (ms: number) => {
    counted += 1
    // یک مکثِ تکی (برگشتن به برگه، اولین رسم) نباید به حسابِ کندیِ همیشگی گذاشته شود
    slow += Math.min(ms, 250)
    if (counted < 45 && slow < 1200) return
    const average = slow / counted
    counted = 0
    slow = 0
    if (average > 110 || (average > 70 && ratio <= 1)) onTooSlow?.()
    else if (average > 27 && ratio > 1) {
      ratio = Math.max(1, ratio * 0.78)
      resize()
    }
  }

  const tick = (now: number) => {
    frame = requestAnimationFrame(tick)
    const ms = last ? now - last : 16
    last = now
    step(Math.min(ms, 50) / 1000)
    draw()
    watchSpeed(ms)
  }

  const resize = () => {
    const width = canvas.clientWidth
    const height = canvas.clientHeight
    if (!width || !height) return
    renderer.setPixelRatio(ratio)
    renderer.setSize(width, height, false)
    camera.aspect = width / height
    camera.updateProjectionMatrix()
    if (ready) draw()
  }

  const point = new Vector3()
  const pick = (x: number, y: number) => {
    let best: Unit = units[0]
    let least = Infinity
    for (const unit of units) {
      const dx = camera.position.x - unit.x
      const dz = camera.position.z - unit.z
      if (dx * Math.sin(unit.turn) + dz * Math.cos(unit.turn) < 2) continue
      point.set(unit.x, unit.y, unit.z).project(camera)
      const gap = Math.hypot(((point.x + 1) / 2 - x) * camera.aspect, (1 - point.y) / 2 - y)
      if (gap < least) {
        least = gap
        best = unit
      }
    }
    return best.unit
  }

  resize()
  place()
  void renderer.compileAsync(scene, camera).then(() => {
    if (disposed) return
    ready = true
    draw()
    // نور و ساختمان ثابت‌اند؛ سایه یک بار حساب می‌شود
    renderer.shadowMap.autoUpdate = false
    onReady()
  })

  return {
    light(set) {
      const all = set === 'all'
      units.forEach(({ unit, floor }, i) => {
        const next = Number(all || set.has(unit) || initiallyLit.has(unit))
        if (next > goal[i] && all && !reduced) delay[i] = floor * 0.16 + (unit % 7) * 0.07
        goal[i] = next
      })
    },
    select(unit) {
      const item = units.find((one) => one.unit === unit)
      ring.visible = Boolean(item)
      if (!item) return
      ring.position.set(
        item.x + Math.sin(item.turn) * 0.42,
        item.y,
        item.z + Math.cos(item.turn) * 0.42,
      )
      ring.rotation.y = item.turn
      age.value = reduced ? 1 : 0
    },
    cabin(up) {
      cabinUp = up
      cabinTime = reduced ? 3 : 0
    },
    sweep() {
      sweepAt = time
    },
    intro() {
      if (!reduced) introAt = 0
    },
    drag(dx, dy) {
      introAt = null
      held = true
      idle = 0
      spin = 0
      const turn = (dx / Math.max(canvas.clientWidth, 1)) * 3.6
      yawGoal -= turn
      velocity = ease(velocity, -turn * 60, 9, 1 / 60)
      pitchGoal = clamp(pitchGoal + (dy / Math.max(canvas.clientHeight, 1)) * 2, PITCH)
    },
    release() {
      held = false
      idle = 0
      settle = 7
      if (reduced) velocity = 0
      velocity = clamp(velocity, [-2.4, 2.4])
    },
    face(unit) {
      const item = units.find((one) => one.unit === unit)
      if (!item) return
      introAt = null
      const full = Math.PI * 2
      yawGoal += ((((item.turn - yawGoal) % full) + full * 1.5) % full) - full / 2
      velocity = 0
      idle = -6
      settle = reduced ? 9 : 2.6
    },
    spin(on) {
      spinning = on
    },
    pick,
    resize,
    run(active) {
      cancelAnimationFrame(frame)
      last = 0
      if (active && !disposed) frame = requestAnimationFrame(tick)
    },
    dispose() {
      disposed = true
      cancelAnimationFrame(frame)
      scene.traverse((item) => {
        if (!(item instanceof Mesh)) return
        const mesh = item as Mesh
        mesh.geometry.dispose()
        for (const material of [mesh.material].flat()) material.dispose()
      })
      glow.dispose()
      renderer.dispose()
    },
  }
}
