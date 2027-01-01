import { Group, Mesh, type ShaderMaterial } from 'three'
import { glassMaterial } from './materials'
import { LOGO_HEIGHT, LOGO_MARK, LOGO_RIBBONS, LOGO_TOWER, LOGO_WINGS } from './shapes'
import { extrude, toShapes } from './solids'

interface LogoLook {
  /** بلندیِ لوگو به متر و ضخامتش به واحدِ خودِ لوگو */
  height: number
  depth: number
  ribbon: readonly [string, number, number]
  towers: readonly [string, number, number]
  glow: number
  haze?: number
}

/** لوگوی کاملِ ساکنا از شیشه‌ی ضخیم: روبانِ بالا، روبانِ پایین با چاکش و سه ساختمان با پنجره‌های خالی */
export function createLogo({ height, depth, ribbon, towers, glow, haze }: LogoLook) {
  const group = new Group()
  const glass = ([color, opacity, edge]: readonly [string, number, number]) =>
    glassMaterial({ color, opacity, edge, glow, haze, reach: LOGO_HEIGHT / 2 })
  const ribbonGlass = glass(ribbon)
  const towerGlass = glass(towers)
  const add = (
    shapes: readonly (readonly string[])[],
    material: ShaderMaterial,
    thick: number,
    out = 0,
  ) => {
    const mesh = new Mesh(extrude(toShapes(shapes), thick, 2.4), material)
    mesh.position.z = out
    group.add(mesh)
  }
  add(LOGO_RIBBONS, ribbonGlass, depth)
  add(LOGO_WINGS, ribbonGlass, depth * 0.5)
  add(LOGO_TOWER, towerGlass, depth * 0.6, depth * 0.18)
  add(LOGO_MARK, ribbonGlass, depth * 0.4, depth * 0.3)
  group.scale.setScalar(height / LOGO_HEIGHT)
  return {
    group,
    sweep: (value: number) => {
      ribbonGlass.uniforms.uSweep.value = value
      towerGlass.uniforms.uSweep.value = value
    },
  }
}
