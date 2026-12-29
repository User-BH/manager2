/*
 * نمایه‌ی رابط برای دستیارِ داشبورد («جزئیات ۵»، بندِ ۱۵).
 *
 * دستیار باید هر کارت، دکمه، جدول، فیلد و فهرستِ هر صفحه را بشناسد. فهرستِ دستی با اولین تغییرِ رابط کهنه می‌شود؛ این اسکریپت
 * از جدولِ مسیرها (`dashboardRoutes.tsx`) به کامپوننتِ هر صفحه می‌رود، درختِ همان صفحه را تا آخرین کامپوننت دنبال می‌کند و
 * نوشته‌های فارسی‌اش را با نوعشان برمی‌دارد.
 *
 *   node scripts/assistant-index.mjs          ساختنِ resources/assistant/ui.json
 *   tests/js/assistantIndex.test.ts           اگر رابط عوض شد و نمایه نه، آزمون می‌افتد
 */
import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import ts from 'typescript'

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const JS = join(ROOT, 'resources/js')
export const OUTPUT = join(ROOT, 'resources/assistant/ui.json')

const PERSIAN = /[\u0600-\u06FF]/
const FIELD =
  /(Field|Select|SelectMenu|Input|Textarea|TextArea|Picker|Switch|Toggle|Checkbox|Radio|Slider|Choice|Choices|input|select|textarea|Uploader|FileDrop|Editor)$/
const BUTTON = /(Button|button|^a$|Link|NavLink|MenuItem|Action|Chip|Tab)$/
const HEADING = /^h[1-6]$|Title$|Header$|legend/
const LABEL_KEYS = new Set([
  'label',
  'title',
  'heading',
  'name',
  'text',
  'action',
  'cta',
  'actionLabel',
  'confirmLabel',
  'submitLabel',
  'aria-label',
  'ariaLabel',
  'legend',
  'caption',
  'header',
  'noun',
])
const HINT_KEYS = new Set([
  'hint',
  'description',
  'help',
  'subtitle',
  'note',
  'placeholder',
  'empty',
  'emptyText',
  'body',
  'tooltip',
  'details',
])
/** کامپوننت‌های پایه نوشته‌ی صفحه نیستند؛ متنشان از ویژگی‌هایی می‌آید که صفحه می‌دهد */
const SKIP = /shared[\\/](ui|hooks|lib|stores|common|types|layout|pwa)[\\/]/

const cache = new Map()
function moduleOf(file) {
  if (cache.has(file)) return cache.get(file)
  const source = ts.createSourceFile(
    file,
    readFileSync(file, 'utf8'),
    ts.ScriptTarget.Latest,
    true,
    file.endsWith('x') ? ts.ScriptKind.TSX : ts.ScriptKind.TS,
  )
  const module = { file, imports: new Map(), locals: new Map(), exports: new Map(), stars: [] }
  cache.set(file, module)
  for (const s of source.statements) {
    if (ts.isImportDeclaration(s)) {
      const from = resolveModule(file, s.moduleSpecifier.text)
      const bindings = s.importClause?.namedBindings
      if (from && bindings && ts.isNamedImports(bindings))
        for (const e of bindings.elements)
          module.imports.set(e.name.text, { file: from, name: (e.propertyName ?? e.name).text })
    } else if (ts.isExportDeclaration(s) && s.moduleSpecifier) {
      const from = resolveModule(file, s.moduleSpecifier.text)
      if (!from) continue
      if (s.exportClause && ts.isNamedExports(s.exportClause))
        for (const e of s.exportClause.elements)
          module.exports.set(e.name.text, { file: from, name: (e.propertyName ?? e.name).text })
      else module.stars.push(from)
    } else if (ts.isVariableStatement(s)) {
      for (const d of s.declarationList.declarations)
        if (ts.isIdentifier(d.name)) module.locals.set(d.name.text, d)
    } else if (
      (ts.isFunctionDeclaration(s) || ts.isClassDeclaration(s) || ts.isEnumDeclaration(s)) &&
      s.name
    ) {
      module.locals.set(s.name.text, s)
    }
  }
  return module
}

function resolveModule(from, specifier) {
  const base = specifier.startsWith('@/')
    ? join(JS, specifier.slice(2))
    : specifier.startsWith('.')
      ? resolve(dirname(from), specifier)
      : null
  if (!base) return null
  return (
    ['', '.tsx', '.ts', '/index.tsx', '/index.ts']
      .map((x) => base + x)
      .find((p) => /\.tsx?$/.test(p) && existsSync(p)) ?? null
  )
}

/** تعریفِ یک نام در یک ماژول، با دنبال‌کردنِ بازصادرات */
function lookup(file, name, depth = 0) {
  if (depth > 8) return null
  const m = moduleOf(file)
  if (m.locals.has(name)) return { file, name, node: m.locals.get(name) }
  const ref = m.imports.get(name) ?? m.exports.get(name)
  if (ref) return lookup(ref.file, ref.name, depth + 1)
  for (const star of m.stars) {
    const found = lookup(star, name, depth + 1)
    if (found) return found
  }
  return null
}

const clean = (text) => text.replace(/\s+/g, ' ').trim()

/** نوشته‌های یک عبارت: رشته، قالب (جای متغیر «…»)، هر دو شاخه‌ی شرط */
function strings(node, out = []) {
  if (!node) return out
  if (ts.isStringLiteralLike(node)) out.push(node.text)
  else if (ts.isTemplateExpression(node))
    out.push(node.head.text + node.templateSpans.map((s) => `…${s.literal.text}`).join(''))
  else if (ts.isConditionalExpression(node)) {
    strings(node.whenTrue, out)
    strings(node.whenFalse, out)
  } else if (ts.isBinaryExpression(node)) {
    strings(node.right, out)
    if (node.operatorToken.kind !== ts.SyntaxKind.AmpersandAmpersandToken) strings(node.left, out)
  } else if (
    ts.isParenthesizedExpression(node) ||
    ts.isJsxExpression(node) ||
    ts.isAsExpression(node)
  )
    strings(node.expression, out)
  return out
}
const persian = (list) => [
  ...new Set(list.map(clean).filter((t) => PERSIAN.test(t) && t.length > 1)),
]

function textOf(element) {
  let text = ''
  for (const child of element.children ?? []) {
    if (ts.isJsxText(child)) text += ` ${child.text} `
    else if (ts.isJsxExpression(child)) text += ` ${persian(strings(child)).join(' / ')} `
    else if (ts.isJsxElement(child)) text += ` ${textOf(child)} `
  }
  return clean(text)
    .replace(/ ([،؛.؟:»])/g, '$1')
    .replace(/« /g, '«')
}

function kindOf(tag) {
  if (FIELD.test(tag)) return 'field'
  if (BUTTON.test(tag)) return 'button'
  if (tag === 'th') return 'column'
  if (HEADING.test(tag)) return 'heading'
  return tag === 'option' ? 'option' : 'part'
}

function collect(start) {
  const seen = new Set()
  const items = new Map()
  const add = (kind, label, hint) => {
    if (label.length > 160) kind = 'text'
    const old = items.get(label)
    const better = !old || old.kind === 'text' || (old.kind === 'part' && kind !== 'text')
    if (better) items.set(label, { kind, hint: hint ?? old?.hint })
    else if (hint && !old.hint) old.hint = hint
  }
  const queue = [start]
  while (queue.length) {
    const { file, name, node } = queue.shift()
    const id = `${file}#${name}`
    if (seen.has(id)) continue
    seen.add(id)
    const module = moduleOf(file)

    const attributes = (tag, list) => {
      const labels = []
      const hints = []
      for (const a of list) {
        if (!ts.isJsxAttribute(a) || !a.initializer) continue
        const key = a.name.getText()
        if (LABEL_KEYS.has(key)) labels.push(...persian(strings(a.initializer)))
        else if (HINT_KEYS.has(key)) hints.push(...persian(strings(a.initializer)))
      }
      return { labels, hints }
    }
    const visit = (n) => {
      if (ts.isJsxElement(n) || ts.isJsxSelfClosingElement(n)) {
        const opening = ts.isJsxElement(n) ? n.openingElement : n
        const tag = opening.tagName.getText()
        const { labels, hints } = attributes(tag, opening.attributes.properties)
        const own = ts.isJsxElement(n) ? textOf(n) : ''
        const kind = kindOf(tag)
        for (const l of labels) add(kind, l, hints.join(' '))
        if (labels.length === 0) for (const h of hints) add(kind === 'field' ? 'field' : 'text', h)
        if (own && PERSIAN.test(own)) {
          if (['button', 'column', 'heading', 'option'].includes(kind) || tag === 'label')
            add(tag === 'label' ? 'field' : kind, own, hints.join(' '))
          else if (/^(p|li|dt|small)$/.test(tag) || (tag === 'span' && own.length < 60))
            add(own.length < 40 ? 'part' : 'text', own)
        }
      } else if (ts.isObjectLiteralExpression(n)) {
        const labels = []
        const hints = []
        let field = false
        for (const p of n.properties) {
          if (!ts.isPropertyAssignment(p)) continue
          const key = p.name.getText().replace(/['"]/g, '')
          if (LABEL_KEYS.has(key)) labels.push(...persian(strings(p.initializer)))
          else if (HINT_KEYS.has(key)) hints.push(...persian(strings(p.initializer)))
          else if (ts.isStringLiteralLike(p.initializer) && PERSIAN.test(p.initializer.text))
            add('option', clean(p.initializer.text))
          if (key === 'register' || key === 'type') field = true
        }
        for (const l of labels) add(field ? 'field' : 'part', l, hints.join(' '))
      }
      if (ts.isIdentifier(n) && !ts.isPropertyAccessExpression(n.parent)) {
        const found =
          module.locals.has(n.text) || module.imports.has(n.text) ? lookup(file, n.text) : null
        if (found && !SKIP.test(found.file)) queue.push(found)
      }
      ts.forEachChild(n, visit)
    }
    visit(node)
  }
  return items
}

/** جدولِ مسیرها: نشانی، داشبورد، و تعریفِ کامپوننتِ صفحه */
function routes() {
  const file = join(JS, 'app/dashboardRoutes.tsx')
  const module = moduleOf(file)
  const importIn = (node) => {
    let found = null
    const walk = (n) => {
      if (ts.isCallExpression(n) && n.expression.kind === ts.SyntaxKind.ImportKeyword)
        found = resolveModule(file, n.arguments[0].text)
      ts.forEachChild(n, walk)
    }
    walk(node)
    return found
  }
  const component = (expression) => {
    if (ts.isIdentifier(expression)) {
      if (expression.text === 'PlatformHome') return lookup(file, 'PlatformHomePage')
      const local = module.locals.get(expression.text)
      return local ? component(local.initializer) : null
    }
    if (!ts.isCallExpression(expression)) return null
    const [load, name] = expression.arguments
    const from = ts.isIdentifier(load) ? importIn(module.locals.get(load.text)) : importIn(load)
    return from && lookup(from, name.text)
  }
  const list = []
  for (const [constant, area] of [
    ['SHARED_ROUTES', 'shared'],
    ['MANAGER_ROUTES', 'manager'],
    ['PLATFORM_ROUTES', 'platform'],
  ]) {
    for (const element of module.locals.get(constant).initializer.elements) {
      const props = Object.fromEntries(
        element.properties.map((p) => [p.name.getText(), p.initializer]),
      )
      list.push({ path: props.path.text, area, target: component(props.page) })
    }
  }
  list.push({
    path: '/dashboard',
    area: 'platform',
    target: component(module.locals.get('PlatformOverview').initializer),
  })
  return list
}

export function buildIndex() {
  const pages = routes().map(({ path, area, target }) => {
    if (!target) throw new Error(`صفحه‌ی مسیر ${path} پیدا نشد`)
    const items = {}
    for (const [label, { kind, hint }] of collect(target))
      (items[kind] ??= []).push(hint ? [label, hint] : [label])
    return { path, area, component: target.name, items }
  })
  return JSON.stringify(pages).replace(/\{"path"/g, '\n{"path"') + '\n'
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const json = buildIndex()
  writeFileSync(OUTPUT, json)
  const pages = JSON.parse(json)
  const count = pages.reduce((n, p) => n + Object.values(p.items).flat().length, 0)
  console.log(`${pages.length} صفحه، ${count} مورد، ${Math.round(json.length / 1024)} KB`)
}
