import { Mesh, PlaneGeometry, ShaderMaterial } from 'three'
import { PANE, units } from './layout'

/** قابِ طلاییِ دورِ پنجره‌ی انتخاب‌شده؛ با موجی باز می‌شود و نرم محو می‌شود */
export function createRing(still: boolean) {
  const material = new ShaderMaterial({
    transparent: true,
    depthWrite: false,
    uniforms: { uAge: { value: 9 }, uFade: { value: 0 } },
    vertexShader: /* glsl */ `
      varying vec2 vP;
      void main() {
        vP = position.xy;
        gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
      }
    `,
    fragmentShader: /* glsl */ `
      uniform float uAge, uFade;
      varying vec2 vP;
      void main() {
        vec2 q = abs(vP) - vec2(${(PANE.width / 2).toFixed(2)}, ${(PANE.height / 2).toFixed(2)});
        float d = length(max(q, 0.0)) + min(max(q.x, q.y), 0.0);
        float line = smoothstep(0.15, 0.05, abs(d - 0.05));
        float halo = exp(-max(d, 0.0) * 3.0) * step(0.0, d) * 0.6;
        float wave = smoothstep(0.16, 0.0, abs(d - uAge * 1.5)) * max(0.0, 1.0 - uAge * 1.1);
        float strength = smoothstep(0.0, 0.18, uAge) * (0.8 + 0.2 * sin(uAge * 4.0));
        float a = ((line + halo) * strength + wave * 0.7 + step(d, 0.0) * 0.1) * uFade;
        gl_FragColor = vec4(mix(vec3(1.0, 0.50, 0.04), vec3(1.0, 0.72, 0.18), line), min(a, 1.0));
        #include <colorspace_fragment>
      }
    `,
  })
  const mesh = new Mesh(new PlaneGeometry(PANE.width + 3, PANE.height + 3), material)
  mesh.visible = false
  mesh.renderOrder = 4
  let wanted = 0
  const { uAge, uFade } = material.uniforms

  return {
    mesh,
    show(unit: number | null) {
      const item = units.find((one) => one.unit === unit)
      wanted = Number(Boolean(item))
      if (!item) return
      mesh.position.set(
        item.x + Math.sin(item.turn) * 0.42,
        item.y,
        item.z + Math.cos(item.turn) * 0.42,
      )
      mesh.rotation.y = item.turn
      uAge.value = still ? 1 : 0
      uFade.value = 1
    },
    update(dt: number) {
      uAge.value += still ? 0 : dt
      if (!wanted) uFade.value = Math.max(0, uFade.value - dt * 2.5)
      mesh.visible = uFade.value > 0
    },
  }
}
