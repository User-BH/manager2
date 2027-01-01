/**
 * صدای اعلان («جزئیات ۸»، بندِ ۵): دو نُتِ کوتاه که خودِ مرورگر می‌سازد؛ فایلِ صوتی ندارد و آفلاین هم کار می‌کند.
 *
 * مرورگرها تا کاربر صفحه را لمس نکند اجازه‌ی صدا نمی‌دهند. اگر اعلان پیش از آن برسد، زنگ نگه داشته می‌شود و با نخستین لمس یا
 * کلید **یک بار** نواخته می‌شود، نه به تعدادِ اعلان‌ها. تنبل‌بار است تا بارگذاریِ اولِ داشبورد سنگین نشود.
 */
const NOTES = [
  { frequency: 880, at: 0 },
  { frequency: 1174.66, at: 0.14 },
]
const NOTE_SECONDS = 0.45
const VOLUME = 0.22
const GESTURES = ['pointerup', 'touchend', 'click', 'keydown'] as const

let context: AudioContext | null = null
let waiting = false

function strike(audio: AudioContext): void {
  for (const { frequency, at } of NOTES) {
    const start = audio.currentTime + at
    const tone = audio.createOscillator()
    const gain = audio.createGain()
    tone.frequency.value = frequency
    gain.gain.setValueAtTime(0.0001, start)
    gain.gain.exponentialRampToValueAtTime(VOLUME, start + 0.015)
    gain.gain.exponentialRampToValueAtTime(0.0001, start + NOTE_SECONDS)
    tone.connect(gain).connect(audio.destination)
    tone.start(start)
    tone.stop(start + NOTE_SECONDS)
  }
}

function afterGesture(audio: AudioContext): void {
  if (waiting) return
  waiting = true
  const stop = () => GESTURES.forEach((name) => window.removeEventListener(name, play, true))
  // شنونده‌ها تا راه افتادنِ واقعیِ صدا می‌مانند: همه‌ی این رویدادها در همه‌ی مرورگرها «لمسِ کاربر» شمرده نمی‌شوند
  function play() {
    void audio
      .resume()
      .then(() => {
        if (!waiting || audio.state !== 'running') return
        waiting = false
        stop()
        strike(audio)
      })
      .catch(() => undefined)
  }
  GESTURES.forEach((name) => window.addEventListener(name, play, true))
}

export async function ring(): Promise<void> {
  if (typeof AudioContext === 'undefined') return
  const audio = (context ??= new AudioContext())
  // بی لمسِ کاربر `resume` در کروم هرگز تمام نمی‌شود؛ پس منتظرش نمی‌مانیم
  if (audio.state !== 'running') {
    await Promise.race([
      audio.resume().catch(() => undefined),
      new Promise((resolve) => setTimeout(resolve, 250)),
    ])
  }
  if (audio.state === 'running') strike(audio)
  else afterGesture(audio)
}

/*
 * ─── کِی زنگ بخورد ─────────────────────────────────────────────────────────
 * یک بار با ورود به داشبورد اگر اعلانِ خوانده‌نشده هست، و هر بار که عددِ **سرور** بالا
 * می‌رود. کم شدنِ خوش‌بینانه‌ی شمارنده پیش از پاسخِ سرور این‌جا دیده نمی‌شود.
 *
 * چند تبِ باز یک بار زنگ می‌زنند: تبِ اول ردّش را در `localStorage` می‌گذارد. فقط عدد و زمان و شناسه‌ی حساب است، نه متنِ اعلان.
 */
const KEY = 'sakena:chime'
/** بازکردنِ چند تب یا رفرشِ پشتِ‌هم */
const ENTRY_WINDOW_MS = 10_000
/** تبِ پس‌زمینه همان اعلان را تا چند دقیقه دیرتر می‌بیند */
const ARRIVAL_WINDOW_MS = 5 * 60_000

interface Mark {
  user: number
  count: number
  at: number
}

/** آخرین عددِ سرور در همین تب؛ null یعنی هنوز پاسخی نیامده */
let last: number | null = null

function readMark(user: number): Mark | null {
  try {
    const mark = JSON.parse(localStorage.getItem(KEY) ?? 'null') as Mark | null
    return mark?.user === user ? mark : null
  } catch {
    return null
  }
}

function writeMark(mark: Mark): void {
  try {
    localStorage.setItem(KEY, JSON.stringify(mark))
  } catch {
    // حافظه بسته است؛ نهایتاً دو تب با هم زنگ می‌زنند
  }
}

/** با هر عددی که سرور می‌دهد صدا زده می‌شود؛ true یعنی همین حالا زنگ بخورد */
export function shouldRing(user: number, count: number, enabled: boolean, now = Date.now()) {
  const before = last
  last = count
  const mark = readMark(user)
  // خوانده‌شدن در هر تب: اعلانِ بعدی، حتی با همان عددِ قبلی، تازه است
  if (mark && count < mark.count) writeMark({ ...mark, count })
  if (!enabled || count === 0 || (before !== null && count <= before)) return false
  const window = before === null ? ENTRY_WINDOW_MS : ARRIVAL_WINDOW_MS
  if (mark && mark.count >= count && now - mark.at < window) return false

  writeMark({ user, count, at: now })
  return true
}

/** هر عددی که سرور می‌دهد، به همان ترتیب */
export function hear(user: number, count: number, enabled: boolean): void {
  if (shouldRing(user, count, enabled)) void ring()
}

/** فقط برای آزمون */
export function forgetSoundState(): void {
  last = null
}
