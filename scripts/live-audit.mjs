/**
 * سنجش زنده‌ی داشبوردها روی محیط داکر (`scripts/live.sh up`).
 *
 *   node scripts/live-audit.mjs [demo.multi,demo.single,...] [360,768,1280] [--shots]
 *
 * هر حساب را وارد می‌کند، همه‌ی پیوندهای منو و صفحه‌های داخلی را در هر عرض باز می‌کند و می‌سنجد:
 * بیرون‌زدگی افقی، فضای خالی پایین، عرض ردیف‌های منو، هدف لمسی کوچک، خطای سرور و خطای جاوااسکریپت.
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { execFileSync } from 'node:child_process'
import { chromium } from '@playwright/test'

const args = process.argv.slice(2).filter((a) => !a.startsWith('--'))
const shots = process.argv.includes('--shots')
const users = (args[0] ?? 'demo.initial,demo.single,demo.multi,demo.admin').split(',')
const widths = (args[1] ?? '360,768,1280').split(',').map(Number)
const BASE = process.argv.includes('--site') ? 'http://localhost:8088' : 'http://localhost:8089'
const OUT =
  process.env.LIVE_OUT ?? `test-results/${process.argv.includes('--site') ? 'live-site' : 'live'}`
const SITE = process.argv.includes('--site') // سایت اصلی محلی (APP_ENV=production)؛ نشست با docker/live/session.php
const KEY = /^PREVIEW_ACCESS_KEY=(.+)$/m.exec(readFileSync('docker/live/preview.env', 'utf8'))?.[1]
const accounts = readFileSync('docker/live/accounts.txt', 'utf8')

const passwordOf = (user) =>
  new RegExp(`${user.replace('.', '\\.')}\\s*\\|\\s*(\\S+)`).exec(accounts)?.[1]

/** در خود صفحه اجرا می‌شود */
function measure() {
  const main = document.querySelector('#main-content')
  const box = main ?? document.documentElement
  const vw = document.documentElement.clientWidth
  const label = (el) =>
    `${el.tagName.toLowerCase()}${el.id ? `#${el.id}` : ''} «${(el.getAttribute('aria-label') ?? el.textContent ?? '').trim().slice(0, 40)}»`
  const shown = (el) => {
    const r = el.getBoundingClientRect()
    const s = getComputedStyle(el)
    return r.width > 1 && r.height > 1 && s.visibility !== 'hidden' && s.opacity !== '0'
  }
  const scrolls = (el) => {
    for (let p = el.parentElement; p && p !== box; p = p.parentElement)
      if (/(auto|scroll|hidden|clip)/.test(getComputedStyle(p).overflowX)) return true
    return false
  }
  const wide = [...box.querySelectorAll('*')].filter((el) => {
    const r = el.getBoundingClientRect()
    return shown(el) && (r.right > vw + 1 || r.left < -1) && !scrolls(el)
  })
  let bottom = 0
  for (const el of box.querySelectorAll('*')) {
    if (el.children.length === 0 && shown(el))
      bottom = Math.max(bottom, el.getBoundingClientRect().bottom + box.scrollTop)
  }
  const top = box.getBoundingClientRect().top
  const small = [
    ...box.querySelectorAll('button, a[href], [role=button], input[type=checkbox], [role=switch]'),
  ].filter((el) => {
    const r = (el.closest('label') ?? el.labels?.[0] ?? el).getBoundingClientRect()
    return shown(el) && (r.height < 24 || r.width < 24) && getComputedStyle(el).display !== 'inline'
  })
  const nav = [...document.querySelectorAll('aside nav')].find(shown)
  const links = nav
    ? [...nav.querySelectorAll('a, [aria-disabled]')].map((a) => a.getBoundingClientRect().width)
    : []
  return {
    overflow: box.scrollWidth - box.clientWidth,
    wide: wide.slice(0, 3).map(label),
    gap:
      box.scrollHeight > box.clientHeight + 1 ? Math.round(box.scrollHeight - (bottom - top)) : 0,
    small: small
      .slice(0, 4)
      .map(
        (el) =>
          `${label(el)} ${Math.round(el.getBoundingClientRect().width)}×${Math.round(el.getBoundingClientRect().height)}`,
      ),
    menu: links.length ? [Math.round(Math.min(...links)), Math.round(nav.clientWidth)] : null,
    alert:
      [...box.querySelectorAll('[role=alert]')].map((e) => e.textContent.trim().slice(0, 90))[0] ??
      null,
  }
}

async function login(context, user) {
  const page = await context.newPage()
  await page.goto(`${BASE}/?preview_access=${KEY}`)
  await page.goto(`${BASE}/auth`)
  // مثل tests/e2e/accounts.ts: ورود مستقیم با API، چون فرم پازل دارد
  const post = (url, data) =>
    page.evaluate(
      async ([url, data]) => {
        await fetch('/api/csrf-token', { credentials: 'include' })
        const xsrf = decodeURIComponent(
          (document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '',
        )
        const headers = {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-XSRF-TOKEN': xsrf,
        }
        const res = await fetch(url, {
          method: 'POST',
          credentials: 'include',
          headers,
          body: JSON.stringify(data),
        })
        return [res.status, await res.text()]
      },
      [url, data],
    )
  if (SITE) {
    const cookie = execFileSync(
      'docker',
      ['exec', '-i', '-u', 'www-data', '-e', `LIVE_USER=${user}`, 'sakena-live-site-1', 'php'],
      { input: readFileSync('docker/live/session.php'), encoding: 'utf8' },
    )
    const { name, value } = JSON.parse(cookie)
    await context.addCookies([
      { name, value: encodeURIComponent(value), url: BASE, httpOnly: true },
    ])
    await page.goto(`${BASE}/auth`)
  } else {
    const reply = await post('/api/login', {
      identifier_type: 'username',
      username: user,
      password: passwordOf(user) ?? '',
    })
    if (reply[0] !== 200) throw new Error(`ورود ${user}: ${reply}`)
  }
  // چندمجتمعی اول صفحه‌ی انتخاب را می‌بیند
  const mine = await page
    .evaluate(() => fetch('/api/v1/account/memberships').then((r) => r.json()))
    .catch(() => ({}))
  if (mine.memberships?.length > 1)
    await post('/api/v1/account/context', {
      complex_id: mine.memberships[Number(process.env.LIVE_PICK ?? 0)].complexId,
    })
  const state = await context.storageState()
  await page.close()
  return state
}

async function audit(browser, user) {
  const first = await browser.newContext()
  const state = await login(first, user)
  await first.close()
  const rows = []
  await Promise.all(
    widths.map(async (width) => {
      const context = await browser.newContext({
        storageState: state,
        viewport: { width, height: width < 700 ? 780 : 860 },
        isMobile: width < 700,
        hasTouch: width < 700,
      })
      const page = await context.newPage()
      const issues = []
      page.on('pageerror', (e) => issues.push(`JS ${e.message.slice(0, 120)}`))
      page.on(
        'response',
        (r) => r.status() >= 500 && issues.push(`HTTP ${r.status()} ${new URL(r.url()).pathname}`),
      )
      await page.goto(`${BASE}/dashboard`)
      await page.locator('#main-content').waitFor()
      const queue = ['/dashboard']
      const menu = await page.evaluate(() =>
        fetch('/api/v1/me')
          .then((r) => r.json())
          .then((d) => JSON.stringify(d.user?.menu ?? [])),
      )
      for (const [, path] of menu.matchAll(/"path":"([^"]+)"/g))
        queue.push(path.replaceAll('\\/', '/'))
      const seen = new Set()
      while (queue.length && seen.size < 90) {
        const path = queue.shift().split('?')[0]
        const shape = path.replace(/\/\d+/g, '/:id')
        if (seen.has(shape)) continue
        seen.add(shape)
        issues.length = 0
        await page.goto(BASE + path, { waitUntil: 'load', timeout: 20_000 })
        await page.waitForLoadState('networkidle', { timeout: 3_000 }).catch(() => {})
        await page.waitForTimeout(350)
        const result = await page
          .evaluate(measure)
          .catch((e) => ({ error: String(e).slice(0, 120) }))
        rows.push({ user, width, path, ...result, issues: [...new Set(issues)] })
        if (shots)
          await page
            .screenshot({
              path: `${OUT}/${user}-${width}${path.replaceAll('/', '_')}.jpg`,
              type: 'jpeg',
              quality: 55,
            })
            .catch(() => {})
        for (const href of await page.$$eval('#main-content a[href^="/"]', (as) =>
          as.map((a) => a.getAttribute('href')),
        )) {
          if (
            !/^\/(api|storage|auth|blog|build|support|demo|receipts|files)|\.(pdf|xlsx)/.test(
              href,
            ) &&
            href !== '/'
          )
            queue.push(href)
        }
      }
      await context.close()
    }),
  )
  return rows
}

mkdirSync(OUT, { recursive: true })
const browser = await chromium.launch()
const all = (await Promise.all(users.map((user) => audit(browser, user)))).flat()
await browser.close()
writeFileSync(`${OUT}/report.json`, JSON.stringify(all, null, 1))

const bad = all.filter(
  (r) =>
    r.error ||
    r.overflow > 1 ||
    r.wide?.length ||
    r.gap > 60 ||
    r.small?.length ||
    r.issues.length ||
    (r.menu && r.menu[0] < r.menu[1] - 40),
)
console.log(`${all.length} صفحه، ${bad.length} با نکته`)
for (const r of bad)
  console.log(
    [
      r.user,
      r.width,
      r.path,
      r.overflow > 1 && `overflow ${r.overflow}`,
      r.wide?.length && `بیرون: ${r.wide[0]}`,
      r.gap > 60 && `gap ${r.gap}`,
      r.menu && r.menu[0] < r.menu[1] - 40 && `menu ${r.menu}`,
      r.small?.length && `small ${r.small.slice(0, 2).join('، ')}`,
      r.issues.join(' ; '),
      r.error,
    ]
      .filter(Boolean)
      .join(' | '),
  )
