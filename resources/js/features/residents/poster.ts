import { encodeQr } from '@/shared/lib/qrCode'

/** متن‌های بالا و زیرِ QR — همان‌ها روی صفحه، در چاپ، در تصویر و در PDF */
export const POSTER = {
  invite: 'به سامانه‌ی مدیریت مجتمع ما بپیوندید',
  steps: [
    'دوربین گوشی را روی این کد بگیرید و پیوند را باز کنید.',
    'با شماره‌ی موبایل خودتان ثبت‌نام کنید یا وارد شوید.',
    'درخواست شما خودکار به مدیر می‌رود؛ پس از تأیید، به مجتمع اضافه می‌شوید.',
  ],
  brand: 'ساکنا — سامانه‌ی مدیریت مجتمع',
} as const

// A4 در ۱۵۰ نقطه بر اینچ
const WIDTH = 1240
const HEIGHT = 1754

/**
 * پوسترِ QR روی canvas (۱۶/۶) — یک طرح برای تصویر و PDF. متنِ فارسی را خودِ مرورگر می‌چیند؛ پس فایل به فونت یا کتابخانه‌ی
 * PDF ِ جدا نیاز ندارد و همیشه همان کدی را دارد که همین حالا روی صفحه است.
 */
export async function drawPoster(link: string, complexName: string): Promise<HTMLCanvasElement> {
  await document.fonts?.ready
  const canvas = document.createElement('canvas')
  canvas.width = WIDTH
  canvas.height = HEIGHT
  const ctx = canvas.getContext('2d')
  if (!ctx) throw new Error('canvas')

  const family = getComputedStyle(document.body).fontFamily || 'sans-serif'
  ctx.fillStyle = 'white'
  ctx.fillRect(0, 0, WIDTH, HEIGHT)
  ctx.fillStyle = 'black'
  ctx.textAlign = 'center'
  ctx.direction = 'rtl'

  const write = (text: string, y: number, size: number, weight: number) => {
    ctx.font = `${weight} ${size}px ${family}`
    // نامِ بلند کوچک می‌شود، نه بریده
    const width = ctx.measureText(text).width
    if (width > WIDTH - 160) ctx.font = `${weight} ${(size * (WIDTH - 160)) / width}px ${family}`
    ctx.fillText(text, WIDTH / 2, y)
  }

  write(complexName, 210, 78, 800)
  write(POSTER.invite, 300, 40, 700)

  const qr = encodeQr(link)
  const cell = Math.floor(800 / (qr.size + 8))
  const extent = cell * qr.size
  const left = (WIDTH - extent) / 2
  const top = 360 + cell * 4
  qr.modules.forEach((row, y) =>
    row.forEach((dark, x) => {
      if (dark) ctx.fillRect(left + x * cell, top + y * cell, cell, cell)
    }),
  )

  POSTER.steps.forEach((step, index) => write(step, 1290 + index * 70, 34, 500))
  write(POSTER.brand, 1600, 34, 700)
  return canvas
}

function toBlob(canvas: HTMLCanvasElement, type: string): Promise<Blob> {
  return new Promise((resolve, reject) =>
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('canvas'))), type, 0.95),
  )
}

export const posterImage = async (link: string, name: string) =>
  toBlob(await drawPoster(link, name), 'image/png')

export async function posterPdf(link: string, name: string): Promise<Blob> {
  const jpeg = await toBlob(await drawPoster(link, name), 'image/jpeg')
  return pdfFromJpeg(new Uint8Array(await jpeg.arrayBuffer()), WIDTH, HEIGHT)
}

/** PDF ِ یک‌صفحه‌ایِ A4 از یک JPEG: پنج شیء و جدولِ نشانی‌ها؛ JPEG بی تغییر (`DCTDecode`) درونش می‌نشیند. */
export function pdfFromJpeg(jpeg: Uint8Array, width: number, height: number): Blob {
  const text = new TextEncoder()
  const parts: Uint8Array[] = []
  const offsets: number[] = []
  let length = 0
  const push = (chunk: string | Uint8Array) => {
    const bytes = typeof chunk === 'string' ? text.encode(chunk) : chunk
    parts.push(bytes)
    length += bytes.length
  }
  const object = (body: string, stream?: Uint8Array) => {
    offsets.push(length)
    push(`${offsets.length} 0 obj\n${body}\n`)
    if (stream) {
      push('stream\n')
      push(stream)
      push('\nendstream\n')
    }
    push('endobj\n')
  }

  const draw = text.encode('q 595 0 0 842 0 0 cm /Im0 Do Q')
  push('%PDF-1.4\n')
  object('<< /Type /Catalog /Pages 2 0 R >>')
  object('<< /Type /Pages /Kids [3 0 R] /Count 1 >>')
  object(
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>',
  )
  object(
    `<< /Type /XObject /Subtype /Image /Width ${width} /Height ${height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.length} >>`,
    jpeg,
  )
  object(`<< /Length ${draw.length} >>`, draw)
  const start = length
  push(`xref\n0 ${offsets.length + 1}\n0000000000 65535 f \n`)
  offsets.forEach((offset) => push(`${String(offset).padStart(10, '0')} 00000 n \n`))
  push(`trailer\n<< /Size ${offsets.length + 1} /Root 1 0 R >>\nstartxref\n${start}\n%%EOF\n`)
  return new Blob(parts as BlobPart[], { type: 'application/pdf' })
}

export function download(blob: Blob, name: string): void {
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = name
  document.body.append(anchor)
  anchor.click()
  anchor.remove()
  // پس از شروعِ دانلود؛ لغوِ فوری در WebKit فایلِ خالی می‌دهد
  window.setTimeout(() => URL.revokeObjectURL(url), 10_000)
}
