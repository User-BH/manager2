import {
  AdditiveBlending,
  BufferAttribute,
  BufferGeometry,
  Color,
  Points,
  ShaderMaterial,
  Vector3,
} from 'three'

/**
 * فشفشه‌های بام.
 *
 * همه‌ی ذره‌ها یک بار ساخته می‌شوند و حرکتشان کاملاً در شیدر حساب می‌شود: هر فریم فقط یک عددِ زمان به کارتِ گرافیک می‌رود.
 * سه نوع ذره: دنباله‌ی موشک (۰)، ترکشِ انفجار (۱) و فواره‌ی جرقه‌ی پای لوگو (۲).
 */

const ROCKETS = 18
const TRAIL = 26
const SPARKS = 140
/** هر جرقه چند نقطه‌ی پشتِ سرِ هم است تا دنباله‌ی نورانی داشته باشد */
const TAIL = 5
const FOUNTAINS = 12
const DROPS = 26
const TOTAL = ROCKETS * (TRAIL + SPARKS * TAIL) + FOUNTAINS * DROPS

/** آخرین پرتاب + اوج گرفتن + خاموش شدنِ آخرین ترکش */
export const SHOW_SECONDS = 7.6

const PALETTE = [
  '#ff1438',
  '#ffa200',
  '#00e07f',
  '#1292ff',
  '#8434ff',
  '#ff5a00',
  '#ff1fa8',
  '#19f5e6',
]

interface Burst {
  at: number
  place: Vector3
  color: Color
}

export function createFireworks(roof: number) {
  const geometry = new BufferGeometry()
  const attribute = (name: string, size: number) => {
    const item = new BufferAttribute(new Float32Array(TOTAL * size), size)
    geometry.setAttribute(name, item)
    return item
  }
  const start = attribute('position', 3)
  const apex = attribute('aApex', 3)
  const speed = attribute('aSpeed', 3)
  /** پرتاب (برای ترکش: شماره‌ی نقطه در دنباله)، انفجار، عمر، نوع */
  const clock = attribute('aClock', 4)
  const tint = attribute('aTint', 3)
  const chance = attribute('aChance', 2)

  const material = new ShaderMaterial({
    transparent: true,
    depthWrite: false,
    blending: AdditiveBlending,
    uniforms: { uTime: { value: 99 }, uScale: { value: 900 } },
    vertexShader: /* glsl */ `
      attribute vec3 aApex, aSpeed, aTint;
      attribute vec4 aClock;
      attribute vec2 aChance;
      uniform float uTime, uScale;
      varying vec4 vColor;
      void main() {
        vec3 p = position;
        float alpha = 0.0;
        float size = 0.3;
        vec3 c = aTint;
        if (aClock.w < 0.5) {
          float t = uTime - aClock.x - aChance.x * 0.34;
          float k = clamp(t / (aClock.y - aClock.x), 0.0, 1.0);
          p = mix(position, aApex, 1.0 - (1.0 - k) * (1.0 - k));
          p.xz += (aChance.y - 0.5) * 0.35 * aChance.x;
          p.y -= aChance.x * aChance.x * 1.2;
          alpha = step(0.0, t) * step(k, 0.999) * (1.0 - aChance.x);
          size = mix(1.1, 0.35, aChance.x);
          c = mix(vec3(1.0, 0.93, 0.72), aTint, aChance.x);
        } else if (aClock.w < 1.5) {
          float late = aClock.x;
          float age = uTime - aClock.y - late * 0.05;
          float life = age / aClock.z;
          p = aApex + aSpeed * (1.0 - exp(-2.3 * age)) / 2.3;
          p.y -= 1.5 * age * age;
          float twinkle = mix(1.0, 0.45 + 0.55 * sin(uTime * 26.0 + aChance.y * 60.0), smoothstep(0.45, 0.8, life));
          alpha = step(0.0, age) * step(life, 1.0) * pow(1.0 - clamp(life, 0.0, 1.0), 0.8) * twinkle * (1.0 - late * 0.19);
          size = mix(1.15, 0.6, life) * (0.8 + aChance.x * 0.4) * (1.0 - late * 0.13);
          c = mix(mix(vec3(1.0), aTint, 0.5), aTint, smoothstep(0.0, 0.1, life)) * 1.25;
        } else {
          float age = mod(uTime + aChance.x * 0.9, 0.9);
          p = position + aSpeed * age;
          p.y -= 5.5 * age * age;
          alpha = (1.0 - age / 0.9) * smoothstep(0.0, 0.2, uTime) * smoothstep(aClock.y, aClock.y - 0.8, uTime);
          size = 0.5;
        }
        vColor = vec4(c, alpha);
        vec4 view = modelViewMatrix * vec4(p, 1.0);
        gl_Position = projectionMatrix * view;
        gl_PointSize = max(1.6, size * uScale / -view.z) * step(0.004, alpha);
      }
    `,
    fragmentShader: /* glsl */ `
      varying vec4 vColor;
      void main() {
        float d = length(gl_PointCoord - 0.5) * 2.0;
        float core = smoothstep(0.55, 0.0, d);
        float a = (core + exp(-d * 3.2) * 0.55) * smoothstep(1.0, 0.7, d) * vColor.a;
        gl_FragColor = vec4(mix(vColor.rgb, vec3(1.0), core * core * 0.22) * a, a);
        #include <colorspace_fragment>
      }
    `,
  })
  const points = new Points(geometry, material)
  points.frustumCulled = false
  points.visible = false
  points.renderOrder = 6

  let bursts: Burst[] = []
  let time = SHOW_SECONDS
  const between = (low: number, high: number) => low + Math.random() * (high - low)

  /** هر بار چیدمان و رنگِ تازه؛ موشک‌ها رو به بیننده و پشتِ بام پخش می‌شوند تا ساختمان جلویشان را نگیرد */
  const seed = (yaw: number) => {
    const right = new Vector3(Math.cos(yaw), 0, -Math.sin(yaw))
    const near = new Vector3(Math.sin(yaw), 0, Math.cos(yaw))
    bursts = []
    let i = 0
    const put = (
      from: Vector3,
      to: Vector3,
      move: Vector3,
      when: number[],
      color: Color,
      a: number,
      b: number,
    ) => {
      start.setXYZ(i, from.x, from.y, from.z)
      apex.setXYZ(i, to.x, to.y, to.z)
      speed.setXYZ(i, move.x, move.y, move.z)
      clock.setXYZW(i, when[0], when[1], when[2], when[3])
      tint.setXYZ(i, color.r, color.g, color.b)
      chance.setXY(i, a, b)
      i += 1
    }
    const none = new Vector3()

    for (let r = 0; r < ROCKETS; r++) {
      // چپ و راست یک در میان، با فاصله‌ی منظم: هیچ گوشه‌ی آسمان خالی نمی‌ماند
      const side = r % 2 ? 1 : -1
      const across = side * (3 + ((r * 7) % 9) * 2.35 + between(-1, 1))
      const place = right.clone().multiplyScalar(across).addScaledVector(near, between(-9, 3))
      place.y = between(30, 43) - Math.abs(across) * 0.22
      const from = right
        .clone()
        .multiplyScalar(side * between(1.5, 5))
        .addScaledVector(near, between(-3, 3))
      from.y = roof
      const launch = r < 3 ? r * 0.16 : (r / ROCKETS) * 3.7 + between(-0.1, 0.1)
      const burst = launch + between(0.8, 1.1)
      const color = new Color(PALETTE[(r * 3 + Math.floor(Math.random() * 3)) % PALETTE.length])
      const second = new Color(PALETTE[Math.floor(Math.random() * PALETTE.length)])
      bursts.push({ at: burst, place, color })

      for (let t = 0; t < TRAIL; t++)
        put(from, place, none, [launch, burst, 1, 0], color, t / TRAIL, Math.random())

      const style = r % 4
      const power = between(17, 25)
      const tilt = new Vector3(between(-1, 1), between(-1, 1), between(-1, 1)).normalize()
      for (let s = 0; s < SPARKS; s++) {
        // پخشِ یکنواختِ فیبوناچی روی کره
        const y = 1 - (2 * (s + 0.5)) / SPARKS
        const around = s * 2.399963
        const flat = Math.sqrt(1 - y * y)
        const way = new Vector3(Math.cos(around) * flat, y, Math.sin(around) * flat)
        if (style === 1) way.addScaledVector(tilt, -way.dot(tilt) * 0.94).normalize()
        const inner = style === 2 && s % 3 === 0
        way.multiplyScalar(
          power * (inner ? 0.48 : style === 3 ? between(0.35, 1) : between(0.9, 1)),
        )
        const shade = inner || (style === 3 && s % 2) ? second : color
        const life = between(1.8, 2.6)
        const size = Math.random()
        const phase = Math.random()
        for (let late = 0; late < TAIL; late++)
          put(from, place, way, [late, burst, life, 1], shade, size, phase)
      }
    }

    const gold = new Color('#ffb347')
    for (let f = 0; f < FOUNTAINS; f++) {
      const angle = (f / FOUNTAINS) * Math.PI * 2
      const from = new Vector3(Math.sin(angle) * 4.3, roof, Math.cos(angle) * 4.3)
      for (let d = 0; d < DROPS; d++) {
        const move = new Vector3(
          Math.sin(angle) * between(0.4, 2.4),
          between(5, 8),
          Math.cos(angle) * between(0.4, 2.4),
        )
        put(from, from, move, [0, 4.6, 1, 2], gold, Math.random(), Math.random())
      }
    }
    for (const item of [start, apex, speed, clock, tint, chance]) item.needsUpdate = true
  }
  seed(0)

  const flash = { color: new Color(0, 0, 0), strength: 0, place: new Vector3(0, 30, 0) }

  return {
    points,
    flash,
    active: () => time < SHOW_SECONDS,
    /** تا نمایشِ قبلی تمام نشده، پرتابِ تازه‌ای نیست */
    launch(yaw: number) {
      if (time < SHOW_SECONDS) return false
      seed(yaw)
      time = 0
      return true
    },
    update(dt: number, scale: number) {
      if (time < SHOW_SECONDS) time += dt
      points.visible = time < SHOW_SECONDS
      material.uniforms.uTime.value = time
      material.uniforms.uScale.value = scale

      // نوری که هر انفجار روی آسمان و ساختمان می‌اندازد
      flash.color.setRGB(0, 0, 0)
      flash.strength = 0
      let brightest = 0
      if (!points.visible) return
      for (const { at, place, color } of bursts) {
        const age = time - at
        if (age < 0 || age > 1.6) continue
        const power = Math.min(age * 9, 1) * Math.exp(-age * 2.6)
        flash.color.r += color.r * power
        flash.color.g += color.g * power
        flash.color.b += color.b * power
        flash.strength += power
        if (power > brightest) {
          brightest = power
          flash.place.copy(place)
        }
      }
    },
    dispose() {
      geometry.dispose()
      material.dispose()
    },
  }
}
