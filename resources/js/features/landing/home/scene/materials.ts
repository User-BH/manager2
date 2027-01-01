import {
  Color,
  DoubleSide,
  type IUniform,
  InstancedBufferAttribute,
  InstancedMesh,
  Object3D,
  PlaneGeometry,
  ShaderMaterial,
  Vector2,
} from 'three'

const OUTPUT = /* glsl */ `
  #include <tonemapping_fragment>
  #include <colorspace_fragment>
`

/** رنگِ غروب بر حسبِ بلندی؛ هم در شیشه‌ها بازتاب می‌شود هم در لوگوی شیشه‌ای */
const DUSK = /* glsl */ `
  vec3 dusk(float h) {
    vec3 low = vec3(0.30, 0.19, 0.25);
    vec3 warm = vec3(1.0, 0.56, 0.34);
    vec3 rose = vec3(0.40, 0.25, 0.42);
    vec3 night = vec3(0.045, 0.09, 0.24);
    vec3 c = mix(low, warm, smoothstep(-0.25, 0.04, h));
    c = mix(c, rose, smoothstep(0.04, 0.28, h));
    return mix(c, night, smoothstep(0.24, 0.75, h));
  }
`

/** آسمان در خودِ قاب کشیده می‌شود (نه روی کره)، پس از هر زاویه‌ای همان غروب پشتِ ساختمان است؛ ابر و خورشید با چرخش جابه‌جا می‌شوند */
export const skyMaterial = () =>
  new ShaderMaterial({
    depthTest: false,
    depthWrite: false,
    uniforms: {
      uYaw: { value: 0 },
      uLift: { value: 0 },
      uTime: { value: 0 },
      uFlash: { value: new Color(0, 0, 0) },
      uShow: { value: 0 },
      uFlashAt: { value: new Vector2(0.5, 0.8) },
    },
    vertexShader: /* glsl */ `
      varying vec2 vUv;
      void main() {
        vUv = uv;
        gl_Position = vec4(position.xy, 1.0, 1.0);
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uYaw, uLift, uTime;
      uniform vec3 uFlash;
      uniform float uShow;
      uniform vec2 uFlashAt;
      varying vec2 vUv;
      float hash(vec2 p) { return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453); }
      float noise(vec2 p) {
        vec2 i = floor(p), f = fract(p);
        f = f * f * (3.0 - 2.0 * f);
        return mix(mix(hash(i), hash(i + vec2(1, 0)), f.x),
                   mix(hash(i + vec2(0, 1)), hash(i + vec2(1, 1)), f.x), f.y);
      }
      void main() {
        float y = vUv.y + uLift * 0.35;
        vec3 c = mix(vec3(0.10, 0.075, 0.15), vec3(0.52, 0.215, 0.115), smoothstep(-0.06, 0.25, y));
        c = mix(c, vec3(0.19, 0.105, 0.20), smoothstep(0.25, 0.44, y));
        c = mix(c, vec3(0.045, 0.065, 0.19), smoothstep(0.38, 0.68, y));
        c = mix(c, vec3(0.009, 0.024, 0.085), smoothstep(0.62, 1.02, y));

        float around = vUv.x * 0.9 - uYaw;
        float sun = pow(max(cos(around - 0.95), 0.0), 6.0) * exp(-pow((y - 0.27) * 4.6, 2.0));
        c += vec3(0.85, 0.36, 0.13) * sun * 0.75;

        vec2 q = vec2(around * 3.2 + uTime * 0.006, y * 11.0);
        float cloud = noise(q) * 0.55 + noise(q * 2.3 + 4.0) * 0.3 + noise(q * 5.1) * 0.15;
        float band = smoothstep(0.12, 0.34, y) * smoothstep(0.86, 0.42, y);
        c = mix(c, c * 0.72 + vec3(0.24, 0.085, 0.085), smoothstep(0.52, 0.86, cloud) * band * 0.55);

        vec2 cell = vec2(around * 46.0, y * 40.0);
        float star = hash(floor(cell));
        float spot = smoothstep(0.12, 0.0, length(fract(cell) - 0.5));
        float twinkle = 0.6 + 0.4 * sin(uTime * (1.0 + star * 2.0) + star * 90.0);
        c += spot * step(0.965, star) * twinkle * smoothstep(0.66, 0.95, y) * 0.8;

        c *= 1.0 - 0.72 * uShow;
        vec2 away = (vUv - uFlashAt) * vec2(1.1, 1.0);
        c += uFlash * (0.012 + 0.16 * exp(-dot(away, away) * 11.0)) * (0.6 + cloud * 0.8);
        gl_FragColor = vec4(c, 1.0);
        ${OUTPUT}
      }
    `,
  })

/**
 * پشتِ هر شیشه یک اتاقِ واقعی‌نماست: پرتوِ نگاه با دیوارها، کف و سقفِ اتاق برخورد داده می‌شود، پس با چرخاندنِ ساختمان داخلِ
 * خانه‌ها جابه‌جا می‌شود. هیچ عکس یا هندسه‌ی اضافه‌ای لازم ندارد. ته اتاق تابلو و مبل است (در ویترین‌ها قفسه) و پرده کمی پشتِ شیشه.
 *
 * ⚠️ داخلِ رشته‌های GLSL کامنتِ فارسی ننویسید: رشته عیناً به خروجی می‌رود و `VisibleTextMarksTest` اعراب را آن‌جا نمی‌پذیرد.
 */
const roomMaterial = () =>
  new ShaderMaterial({
    uniforms: { uTime: { value: 0 } },
    vertexShader: /* glsl */ `
      attribute float aLit;
      attribute float aSeed;
      attribute float aShop;
      varying vec2 vP, vSize;
      varying vec3 vD;
      varying float vLit, vSeed, vShop;
      void main() {
        mat4 m = modelMatrix * instanceMatrix;
        vSize = vec2(length(m[0].xyz), length(m[1].xyz));
        vec4 world = m * vec4(position, 1.0);
        vec3 d = world.xyz - cameraPosition;
        vD = vec3(dot(d, m[0].xyz) / vSize.x, dot(d, m[1].xyz) / vSize.y, dot(d, normalize(m[2].xyz)));
        vP = position.xy * vSize;
        vLit = aLit;
        vSeed = aSeed;
        vShop = aShop;
        gl_Position = projectionMatrix * viewMatrix * world;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uTime;
      varying vec2 vP, vSize;
      varying vec3 vD;
      varying float vLit, vSeed, vShop;
      ${DUSK}
      float rnd(float n) { return fract(sin(vSeed * 78.233 + n * 37.719) * 43758.5453); }
      float box(vec2 p, vec2 c, vec2 h) {
        vec2 q = abs(p - c) - h;
        float w = max(fwidth(p.x), fwidth(p.y)) + 0.004;
        return 1.0 - smoothstep(0.0, w, max(q.x, q.y));
      }
      void main() {
        vec3 d = normalize(vD);
        d.z = min(d.z, -0.02);
        vec2 half_ = vSize * 0.5;
        vec3 room = vec3(half_.x * mix(1.5, 1.08, vShop), half_.y + mix(0.35, 0.1, vShop), mix(3.4, 4.6, vShop));

        vec2 side = (sign(d.xy) * room.xy - vP) / (d.xy + vec2(1e-5));
        float back = -room.z / d.z;
        float wallT = min(side.x, side.y);
        float t = min(back, wallT);
        vec3 hit = vec3(vP, 0.0) + d * t;

        vec3 tint = mix(vec3(1.0, 0.47, 0.15), vec3(1.0, 0.61, 0.28), rnd(1.0));
        vec3 wall = mix(vec3(0.86, 0.76, 0.62), vec3(0.70, 0.74, 0.66), step(0.72, rnd(2.0)));
        vec3 surface = wall;
        if (wallT < back && side.y <= side.x) surface = d.y < 0.0 ? vec3(0.46, 0.29, 0.17) : vec3(0.95, 0.9, 0.82);
        else if (wallT < back) surface = wall * 0.82;
        else {
          float floorY = -room.y;
          float art = box(hit.xy, vec2((rnd(3.0) - 0.5) * 0.9, 0.35), vec2(0.34, 0.25)) * (1.0 - vShop) * step(0.35, rnd(4.0));
          surface = mix(surface, mix(vec3(0.10, 0.34, 0.30), vec3(0.62, 0.30, 0.18), rnd(5.0)), art * 0.85);
          float rows = step(0.16, fract((hit.y - floorY) * 1.55)) * step(0.1, fract(hit.x * 2.1 + rnd(9.0)));
          float shelf = box(hit.xy, vec2((rnd(6.0) - 0.5) * room.x * 0.8, floorY + 1.45), vec2(room.x * 0.42, 1.3)) * vShop;
          surface = mix(surface, mix(vec3(0.30, 0.17, 0.09), vec3(0.85, 0.66, 0.42), rows * (0.55 + 0.45 * rnd(floor(hit.x * 2.1) + floor(hit.y * 1.55) * 7.0))), shelf);
          float sofa = box(hit.xy, vec2((rnd(7.0) - 0.5) * 0.7, floorY + 0.5), vec2(0.95, 0.42)) * (1.0 - vShop);
          surface = mix(surface, mix(vec3(0.13, 0.30, 0.27), vec3(0.42, 0.33, 0.27), rnd(8.0)), sofa);
        }

        vec3 lamp = vec3((rnd(10.0) - 0.5) * room.x * 0.6, room.y - mix(0.55, 0.9, vShop), -room.z * 0.45);
        vec3 toLamp = lamp - hit;
        float light = 0.24 + 1.15 / (1.0 + dot(toLamp, toLamp) * 0.5);
        vec3 glowing = surface * tint * light * 1.25;
        vec3 away = lamp - vec3(vP, 0.0);
        float ray = length(away - d * dot(away, d));
        glowing += tint * (smoothstep(0.17, 0.11, ray) * 1.6 + 0.16 / (1.0 + ray * ray * 14.0));

        vec2 c = vP + d.xy * (0.16 / -d.z);
        float open = half_.x * mix(0.28, 0.82, rnd(11.0));
        float cloth = smoothstep(open - 0.03, open + 0.03, abs(c.x + (rnd(12.0) - 0.5) * 0.3)) * (1.0 - vShop);
        float fold = 0.72 + 0.28 * cos(c.x * 26.0 + sin(c.y * 1.5) * 0.6);
        glowing = mix(glowing, tint * vec3(0.92, 0.80, 0.66) * fold * 0.72, cloth * 0.9);

        vec3 unlit = mix(vec3(0.014, 0.024, 0.046) + surface * 0.014, vec3(0.05, 0.062, 0.10) * fold, cloth * 0.75);
        vec3 color = mix(unlit, glowing, vLit);

        float facing = -d.z;
        float fresnel = 0.07 + 0.75 * pow(1.0 - facing, 3.5);
        vec3 mirrored = dusk(d.y + 0.34 + (rnd(13.0) - 0.5) * 0.12 + vP.y * 0.05);
        color = mix(color, mirrored, fresnel * mix(0.95, 0.42, vLit));
        gl_FragColor = vec4(color, 1.0);
        ${OUTPUT}
      }
    `,
  })

export interface Pane {
  x: number
  y: number
  z: number
  turn: number
  width: number
  height: number
  lit: number
  shop: boolean
}

export function createPanes(panes: readonly Pane[]) {
  const geometry = new PlaneGeometry(1, 1)
  const lit = new InstancedBufferAttribute(
    Float32Array.from(panes, (pane) => pane.lit),
    1,
  )
  geometry.setAttribute('aLit', lit)
  geometry.setAttribute(
    'aSeed',
    new InstancedBufferAttribute(
      Float32Array.from(panes, (_, i) => (i * 0.618034) % 1),
      1,
    ),
  )
  geometry.setAttribute(
    'aShop',
    new InstancedBufferAttribute(
      Float32Array.from(panes, (pane) => Number(pane.shop)),
      1,
    ),
  )
  const material = roomMaterial()
  const mesh = new InstancedMesh(geometry, material, panes.length)
  const place = new Object3D()
  panes.forEach((pane, i) => {
    place.position.set(pane.x, pane.y, pane.z)
    place.rotation.set(0, pane.turn, 0)
    place.scale.set(pane.width, pane.height, 1)
    place.updateMatrix()
    mesh.setMatrixAt(i, place.matrix)
  })
  mesh.frustumCulled = false
  return { mesh, material, lit }
}

interface GlassOptions {
  color: string
  /** شفافیتِ روبه‌رو و لبه؛ لبه‌ها پرترند تا ضخامت دیده شود */
  opacity: number
  edge: number
  /** نورِ خودِ شیشه در تاریکی */
  glow: number
  /** نیمِ بلندیِ شکل در فضای خودش؛ نوار نور از پایین تا بالای آن می‌رود */
  reach: number
}

export function glassMaterial({ color, opacity, edge, glow, reach }: GlassOptions) {
  const material = new ShaderMaterial({
    transparent: true,
    depthWrite: false,
    side: DoubleSide,
    uniforms: {
      uColor: { value: new Color(color) },
      uOpacity: { value: opacity },
      uEdge: { value: edge },
      uGlow: { value: glow },
      uReach: { value: reach },
      uSweep: { value: -2 },
    } satisfies Record<string, IUniform>,
    vertexShader: /* glsl */ `
      varying vec3 vN, vV, vW;
      varying vec2 vP;
      varying float vSideness;
      void main() {
        vec4 world = modelMatrix * vec4(position, 1.0);
        vW = world.xyz;
        vN = normalize(mat3(modelMatrix) * normal);
        vV = cameraPosition - world.xyz;
        vP = position.xy;
        vSideness = 1.0 - abs(normal.z);
        gl_Position = projectionMatrix * viewMatrix * world;
      }
    `,
    fragmentShader: /* glsl */ `
      uniform vec3 uColor;
      uniform float uOpacity, uEdge, uGlow, uReach, uSweep;
      varying vec3 vN, vV, vW;
      varying vec2 vP;
      varying float vSideness;
      ${DUSK}
      void main() {
        vec3 v = normalize(vV);
        vec3 n = normalize(vN);
        if (!gl_FrontFacing) n = -n;
        float facing = clamp(abs(dot(n, v)), 0.0, 1.0);
        float fresnel = pow(1.0 - facing, 3.0);
        vec3 mirrored = dusk(reflect(-v, n).y * 0.8 + 0.28);
        vec3 sun = normalize(vec3(0.62, 0.42, 0.66));
        float shine = pow(max(dot(reflect(-v, n), sun), 0.0), 42.0);
        float shade = 0.62 + 0.38 * dot(n, normalize(vec3(0.35, 0.75, 0.55)));
        float side = smoothstep(0.15, 0.7, vSideness);

        vec3 c = uColor * (shade * 0.75 + uGlow) + mirrored * (0.10 + fresnel * 0.65) + vec3(1.0, 0.88, 0.7) * shine * 0.8;
        c += uColor * side * 0.55;
        float line = vP.y + vP.x * 0.35;
        float sweep = exp(-pow((line / uReach - uSweep) * 5.5, 2.0));
        c += vec3(0.75, 1.0, 0.88) * sweep * 0.9;
        float a = mix(uOpacity, uEdge, max(side, fresnel)) + sweep * 0.3 + shine * 0.3;
        gl_FragColor = vec4(c, clamp(a, 0.0, 1.0));
        ${OUTPUT}
      }
    `,
  })
  material.forceSinglePass = false
  return material
}
