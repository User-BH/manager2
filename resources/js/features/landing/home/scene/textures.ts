import { CanvasTexture, RepeatWrapping, SRGBColorSpace } from 'three'

/** عددِ شبه‌تصادفیِ تکرارپذیر: صحنه هر بار عینِ عکسِ پوستر ساخته می‌شود */
export function seeded(seed: number) {
  let state = seed
  return () => {
    state = (state * 16807) % 2147483647
    return (state - 1) / 2147483646
  }
}

function paint(
  width: number,
  height: number,
  draw: (context: CanvasRenderingContext2D) => void,
  repeat = false,
) {
  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  const context = canvas.getContext('2d')
  if (!context) throw new Error('2d canvas is not available')
  draw(context)
  const texture = new CanvasTexture(canvas)
  texture.colorSpace = SRGBColorSpace
  texture.anisotropy = 8
  if (repeat) texture.wrapS = texture.wrapT = RepeatWrapping
  return texture
}

function speckle(
  context: CanvasRenderingContext2D,
  size: number,
  random: () => number,
  count: number,
) {
  for (let i = 0; i < count; i++) {
    const light = random() > 0.5
    context.fillStyle = light ? 'rgba(255,246,232,0.05)' : 'rgba(70,58,50,0.055)'
    const w = 1 + random() * 9
    context.fillRect(random() * size, random() * size, w, 1 + random() * 2.4)
  }
}

/** سنگِ نما: چهار رج با درزِ باریک و رگه‌ی ملایم */
export const stoneTexture = () =>
  paint(
    512,
    512,
    (context) => {
      const random = seeded(7)
      const rows = 5
      const height = 512 / rows
      for (let row = 0; row < rows; row++) {
        const shift = row % 2 ? 128 : 0
        for (let column = -1; column < 2; column++) {
          const tone = 196 + random() * 20
          context.fillStyle = `rgb(${tone},${tone - 7},${tone - 24})`
          context.fillRect(column * 256 + shift, row * height, 256, height)
        }
      }
      speckle(context, 512, random, 5200)
      context.fillStyle = 'rgba(74,62,54,0.5)'
      for (let row = 0; row < rows; row++) {
        context.fillRect(0, row * height, 512, 2)
        for (const x of [0, 256]) context.fillRect(x + (row % 2 ? 128 : 0), row * height, 2, height)
      }
    },
    true,
  )

/** سنگ‌فرشِ میدان */
export const pavingTexture = () =>
  paint(
    512,
    512,
    (context) => {
      const random = seeded(21)
      for (let row = 0; row < 8; row++) {
        for (let column = 0; column < 4; column++) {
          const tone = 132 + random() * 26
          context.fillStyle = `rgb(${tone},${tone - 4},${tone - 3})`
          context.fillRect(column * 128 + (row % 2 ? 64 : 0), row * 64, 128, 64)
          if (row % 2) context.fillRect(column * 128 - 448, row * 64, 128, 64)
        }
      }
      speckle(context, 512, random, 4200)
      context.fillStyle = 'rgba(34,32,40,0.55)'
      for (let row = 0; row < 8; row++) {
        context.fillRect(0, row * 64, 512, 2)
        for (let column = 0; column < 4; column++)
          context.fillRect(column * 128 + (row % 2 ? 64 : 0), row * 64, 2, 64)
      }
    },
    true,
  )

/** لکه‌ی نرمِ نور یا سایه */
export const glowTexture = () =>
  paint(128, 128, (context) => {
    const gradient = context.createRadialGradient(64, 64, 0, 64, 64, 64)
    gradient.addColorStop(0, 'rgba(255,255,255,1)')
    gradient.addColorStop(0.35, 'rgba(255,255,255,0.5)')
    gradient.addColorStop(0.7, 'rgba(255,255,255,0.12)')
    gradient.addColorStop(1, 'rgba(255,255,255,0)')
    context.fillStyle = gradient
    context.fillRect(0, 0, 128, 128)
  })

/** برگ: لکه‌های ریزِ روشن و تیره که در رنگِ هر درخت ضرب می‌شود */
export const leafTexture = () =>
  paint(
    256,
    256,
    (context) => {
      const random = seeded(64)
      context.fillStyle = '#6d6d6d'
      context.fillRect(0, 0, 256, 256)
      for (let i = 0; i < 2600; i++) {
        const tone = 50 + random() * 190
        context.fillStyle = `rgba(${tone},${tone},${tone * 0.85},0.75)`
        context.beginPath()
        context.ellipse(
          random() * 256,
          random() * 256,
          2 + random() * 3.5,
          1.5 + random() * 2,
          random() * 3,
          0,
          7,
        )
        context.fill()
      }
    },
    true,
  )
