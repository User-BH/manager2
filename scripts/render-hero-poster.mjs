/**
 * عکسِ پوسترِ هیرو را از خودِ صحنه‌ی سه‌بعدی می‌گیرد: `resources/images/hero-building.webp`.
 *
 * پس از هر تغییر در `features/landing/home/scene` دوباره اجرا کنید، وگرنه هنگامِ نشستنِ صحنه روی عکس پرش دیده می‌شود.
 * اجرا: `node scripts/render-hero-poster.mjs`
 */
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import { chromium } from '@playwright/test'
import { rolldown } from 'rolldown'

const scene = resolve('resources/js/features/landing/home/scene').replaceAll('\\', '/')
const folder = mkdtempSync(join(tmpdir(), 'hero-'))
const entry = join(folder, 'entry.ts')
writeFileSync(
  entry,
  `import { createHeroScene } from '${scene}/createHeroScene'
import { initiallyLit } from '${scene}/layout'
Object.assign(window, { render: (canvas, onReady) => createHeroScene({ canvas, reduced: true, initiallyLit, onReady, context: canvas.getContext('webgl2', { antialias: true }) }) })`,
)

const bundle = await rolldown({ input: entry, resolve: { modules: [resolve('node_modules')] } })
const { output } = await bundle.generate({ format: 'iife' })
rmSync(folder, { recursive: true })

const browser = await chromium.launch({ args: ['--ignore-gpu-blocklist', '--enable-gpu'] })
const page = await browser.newPage({ viewport: { width: 640, height: 573 }, deviceScaleFactor: 2 })
await page.setContent(
  '<style>body{margin:0}canvas{display:block;width:100vw;height:100vh}</style><canvas></canvas>',
)
await page.addScriptTag({ content: output[0].code })
const data = await page.evaluate(
  () =>
    new Promise((done) => {
      const canvas = document.querySelector('canvas')
      const live = window.render(canvas, () => {
        // رسم و خواندن در یک گام؛ بافرِ WebGL پس از هر فریم پاک می‌شود
        live.resize()
        done(canvas.toDataURL('image/webp', 0.86))
      })
    }),
)
await browser.close()

const file = Buffer.from(data.split(',')[1], 'base64')
writeFileSync('resources/images/hero-building.webp', file)
console.log(`hero-building.webp — ${Math.round(file.length / 1024)}KB`)
