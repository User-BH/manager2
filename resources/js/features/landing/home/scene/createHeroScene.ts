import {
  ACESFilmicToneMapping,
  Box3,
  DirectionalLight,
  HemisphereLight,
  Matrix4,
  Mesh,
  type Object3D,
  PCFShadowMap,
  PerspectiveCamera,
  PlaneGeometry,
  PointLight,
  Ray as ThreeRay,
  Raycaster,
  Scene,
  type Vector2,
  Vector3,
  WebGLRenderer,
} from 'three'
import { createBuilding } from './building'
import { createFireworks } from './fireworks'
import { units } from './layout'
import { createLogo } from './logo'
import { skyMaterial } from './materials'
import { FOV, REST, paneUnder, rayAt, type View } from './pick'
import { createRing } from './ring'
import { createSurroundings } from './surroundings'
import { glowTexture } from './textures'

export type Hit = { kind: 'unit'; unit: number } | { kind: 'logo' } | null

export interface HeroScene {
  /** قابِ طلایی دورِ یک پنجره؛ با `null` نرم محو می‌شود */
  select: (unit: number | null) => void
  /** کاربر ساختمان را گرفته است؛ تا رها نکند چرخشِ خودکار صبر می‌کند */
  grab: () => void
  /** چرخاندن با کشیدن؛ پیکسل */
  drag: (dx: number, dy: number) => void
  release: () => void
  /** رساندنِ دوربین به روبه‌روی یک واحد (صفحه‌کلید) */
  face: (unit: number) => void
  /** چیزی که دقیقاً زیرِ نقطه است؛ مختصات بین ۰ و ۱ از گوشه‌ی بالا‌چپ، `slack` ارفاق به متر */
  pick: (x: number, y: number, slack: number) => Hit
  /** فشفشه از بام؛ تا نمایشِ قبلی تمام نشده کاری نمی‌کند */
  celebrate: () => void
  resize: () => void
  run: (active: boolean) => void
  /** پس از برگشتنِ کارتِ گرافیک */
  restored: () => void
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
}

const PITCH = [-0.08, 1.4] as const
/** یک دورِ کامل در حدودِ یک دقیقه */
const SPIN_SPEED = 0.11
/** پس از رها کردن، چرخشِ خودکار از سر گرفته می‌شود */
const RESUME_AFTER = 1
const LOWEST_RATIO = 0.6

const ease = (value: number, target: number, rate: number, dt: number) =>
  target + (value - target) * Math.exp(-rate * dt)
const clamp = (value: number, [min, max]: readonly [number, number]) =>
  Math.min(max, Math.max(min, value))

export function createHeroScene({
  canvas,
  context,
  reduced,
  initiallyLit,
  onReady,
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
  const target = new Vector3(0, REST.height, 0)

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
  scene.add(roofLogo.group)

  const ring = createRing(reduced)
  scene.add(ring.mesh)

  const fireworks = createFireworks(building.roofY)
  // همیشه هست و فقط شدتش عوض می‌شود؛ افزودنِ چراغ در لحظه همه‌ی شیدرها را از نو می‌ساخت
  const flash = new DirectionalLight('#ffffff', 0)
  flash.position.set(0, 60, 20)
  scene.add(fireworks.points, flash)

  // ─── حالت ───────────────────────────────────────────────────────────
  const lit = building.rooms.lit
  const goal = Float32Array.from(lit.array as Float32Array)
  const delay = new Float32Array(units.length)
  units.forEach(({ unit }, i) => {
    goal[i] = Number(initiallyLit.has(unit))
    lit.setX(i, goal[i])
  })

  let yaw = REST.yaw
  let pitch = REST.pitch
  let yawGoal = yaw
  let pitchGoal = pitch
  let velocity = 0
  let held = false
  let draggedAt = -Infinity
  let dragged = false
  /** جهتِ چرخشِ خودکار همان جهتی است که کاربر آخرین بار چرخانده */
  let way = 1
  let spin = 0
  let idle = RESUME_AFTER
  let settle = 7
  let roofYaw = yaw
  let show = 0
  let time = 0
  let litAt = 1.1
  let blinkAt = 9
  let sweepAt = 1.5
  let frame = 0
  let last = 0
  let stoppedAt = 0
  let slow = 0
  let counted = 0
  let rest = 0
  let disposed = false
  let ready = false
  let ratio = Math.min(window.devicePixelRatio || 1, 2)

  const view = (): View => ({
    yaw,
    pitch,
    // هنگامِ فشفشه دوربین کمی عقب و بالا می‌رود تا آسمانِ بیشتری دیده شود
    distance: REST.distance + (reduced ? 0 : show * 17),
    height: REST.height + (reduced ? 0 : show * 5.5),
  })

  const place = () => {
    const now = view()
    target.y = now.height
    camera.position.set(...rayAt(now, 0.5, 0.5, 1).origin)
    camera.lookAt(target)
    camera.updateMatrixWorld()
    roofLogo.group.rotation.y = roofYaw - 0.36 + Math.sin(time * 0.5) * 0.16
    sky.uniforms.uYaw.value = yaw
    sky.uniforms.uLift.value = -(pitch - REST.pitch)
  }

  const turnLights = () => {
    if (time > litAt) {
      litAt = Infinity
      units.forEach(({ floor, unit }, i) => {
        if (!goal[i]) delay[i] = reduced ? 0 : floor * 0.16 + (unit % 7) * 0.07
        goal[i] = 1
      })
    }
    // زندگیِ خانه‌ها: گاهی چراغی خاموش و چراغِ خاموشِ قبلی روشن می‌شود
    if (!reduced && time > blinkAt) {
      blinkAt = time + 2.2
      goal.fill(1)
      goal[Math.floor(Math.random() * units.length)] = 0
    }
  }

  const fadeLights = (dt: number) => {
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
  }

  const spot = new Vector3()
  const celebrateStep = (dt: number) => {
    fireworks.update(dt, canvas.height / (2 * Math.tan((FOV * Math.PI) / 360)))
    show = ease(show, Number(fireworks.active()), 2.2, dt)
    sky.uniforms.uShow.value = show
    const { color, strength, place: at } = fireworks.flash
    const sky_ = sky.uniforms as { uFlash: { value: typeof color }; uFlashAt: { value: Vector2 } }
    sky_.uFlash.value.copy(color)
    if (!strength) {
      flash.intensity = 0
      return
    }
    spot.copy(at).project(camera)
    sky_.uFlashAt.value.set((spot.x + 1) / 2, (spot.y + 1) / 2)
    flash.color.copy(color).multiplyScalar(1 / strength)
    flash.intensity = Math.min(strength, 1.6) * 1.1
  }

  const step = (dt: number) => {
    time += dt
    sky.uniforms.uTime.value = time
    settle = Math.min(settle + dt * 1.1, 9)

    if (!held) {
      yawGoal += velocity * dt
      velocity *= Math.exp(-2.6 * dt)
      idle += dt
      spin = ease(spin, !reduced && idle >= RESUME_AFTER ? SPIN_SPEED * way : 0, 1.6, dt)
      yawGoal += spin * dt
      if (!reduced && idle > 3) pitchGoal = ease(pitchGoal, REST.pitch, 0.4, dt)
    }
    yaw = ease(yaw, yawGoal, held ? 18 : settle, dt)
    pitch = ease(pitch, pitchGoal, held ? 18 : settle, dt)
    // عقب‌ماندنِ لوگو سقف دارد تا هیچ‌وقت از لبه دیده نشود
    roofYaw = clamp(ease(roofYaw, yaw, 2.4, dt), [yaw - 0.45, yaw + 0.45])

    turnLights()
    fadeLights(dt)
    ring.update(dt)
    celebrateStep(dt)

    const [low, high] = building.cabinRange
    const rise = reduced ? 1 : (1 - Math.cos(time * 0.34)) / 2
    building.cabins[0].position.y = low + (high - low) * rise
    building.cabins[1].position.y = high - (high - low) * rise

    if (time - sweepAt > 9 && !reduced) sweepAt = time
    roofLogo.sweep(-1.6 + (time - sweepAt) * 1.5)
    if (!reduced) surroundings.update(time)
  }

  const draw = () => {
    place()
    renderer.render(scene, camera)
  }

  /**
   * دستگاهِ کند: اول وضوح پله‌پله کم می‌شود و بعد فریم‌ها یکی در میان کشیده می‌شوند. صحنه هیچ‌وقت خاموش نمی‌شود.
   *
   * ⚠️ پیش‌تر در کندی عکس جای صحنه را می‌گرفت. کندیِ گذرای اسکرول یا برگه‌ی پنهان هم به همان حساب می‌آمد و ساختمان برای همیشه
   * از حرکت می‌افتاد؛ برای همین فاصله‌های بلند (مکثِ خودِ مرورگر) اصلاً شمرده نمی‌شوند.
   */
  const watchSpeed = (ms: number) => {
    if (ms > 200) return
    counted += 1
    slow += ms
    if (counted < 60) return
    const average = slow / counted
    counted = 0
    slow = 0
    if (average < 27) return
    if (ratio > LOWEST_RATIO) {
      ratio = Math.max(LOWEST_RATIO, ratio * 0.78)
      resize()
    } else if (average > 60) rest = 50
  }

  const tick = (now: number) => {
    frame = requestAnimationFrame(tick)
    const ms = last ? now - last : 16
    if (ms < rest) return
    last = now
    step(Math.min(ms, 100) / 1000)
    draw()
    if (!rest) watchSpeed(ms)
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

  const caster = new Raycaster()
  const solids: Object3D[] = []
  for (const group of [building.group, surroundings.group]) {
    group.traverse((item) => {
      if (!(item instanceof Mesh) || item === building.rooms.mesh) return
      const mesh = item as Mesh
      if (![mesh.material].flat().some((material) => material.transparent)) solids.push(mesh)
    })
  }
  const logoBox = new Box3(new Vector3(-150, -196, -30), new Vector3(150, 196, 30))
  const inverse = new Matrix4()
  const local = new ThreeRay()
  const touch = new Vector3()

  const pick = (x: number, y: number, slack: number): Hit => {
    const ray = rayAt(view(), x, y, camera.aspect)
    caster.ray.origin.set(...ray.origin)
    caster.ray.direction.set(...ray.direction)
    // درخت، نوشته یا دیوارِ جلوتر، پنجره‌ی پشتش را می‌پوشاند
    const wall = caster.intersectObjects(solids, false)[0]?.distance ?? Infinity

    inverse.copy(roofLogo.group.matrixWorld).invert()
    local.copy(caster.ray).applyMatrix4(inverse)
    if (local.intersectBox(logoBox, touch)) {
      const distance = touch.applyMatrix4(roofLogo.group.matrixWorld).distanceTo(caster.ray.origin)
      if (distance < wall + 1) return { kind: 'logo' }
    }
    const pane = paneUnder(ray, slack, wall + 1.2)
    return pane && { kind: 'unit', unit: pane.unit }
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
    select(unit) {
      ring.show(unit)
      if (!unit) return
      goal[unit - 1] = 1
      delay[unit - 1] = 0
    },
    grab() {
      held = true
      dragged = false
      velocity = 0
      yawGoal = yaw
    },
    drag(dx, dy) {
      const now = performance.now()
      const turn = (dx / Math.max(canvas.clientWidth, 1)) * 3.8
      const gap = clamp((now - draggedAt) / 1000, [0.008, 0.1])
      held = true
      dragged = true
      draggedAt = now
      spin = 0
      yawGoal -= turn
      velocity = velocity * 0.5 - (turn / gap) * 0.5
      if (turn) way = -Math.sign(turn)
      pitchGoal = clamp(pitchGoal + (dy / Math.max(canvas.clientHeight, 1)) * 2.4, PITCH)
    },
    release() {
      held = false
      if (!dragged) return
      // مکث پیش از رها کردن یعنی «همین‌جا بماند»، نه پرتاب
      const thrown = !reduced && performance.now() - draggedAt < 90
      velocity = thrown ? clamp(velocity, [-2.2, 2.2]) : 0
      idle = 0
      settle = 8
    },
    face(unit) {
      const item = units.find((one) => one.unit === unit)
      if (!item) return
      const full = Math.PI * 2
      yawGoal += ((((item.turn - yawGoal) % full) + full * 1.5) % full) - full / 2
      velocity = 0
      spin = 0
      idle = RESUME_AFTER - 2.5
      settle = reduced ? 9 : 2.6
    },
    pick,
    celebrate() {
      if (fireworks.launch(yaw)) sweepAt = time
    },
    resize,
    run(active) {
      cancelAnimationFrame(frame)
      last = 0
      if (!active || disposed) {
        stoppedAt = stoppedAt || performance.now()
        return
      }
      // زمانی که بیرون از دید گذشته هم حساب می‌شود؛ انگار ساختمان و ماشین‌ها در نبودِ بیننده هم در حرکت بوده‌اند
      if (stoppedAt) {
        const gone = (performance.now() - stoppedAt) / 1000
        time += gone
        yawGoal += spin * gone
        yaw = yawGoal
        roofYaw = yaw
        stoppedAt = 0
      }
      held = false
      frame = requestAnimationFrame(tick)
    },
    restored() {
      renderer.shadowMap.needsUpdate = true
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
      fireworks.dispose()
      glow.dispose()
      renderer.dispose()
    },
  }
}
