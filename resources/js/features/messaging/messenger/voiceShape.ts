/** شکلِ موج و مدتِ واقعیِ یک پیامِ صوتی — جدا از پخش‌کننده تا بی‌رندر آزموده شود */

export interface VoiceShape {
  /** بلندیِ هر میله، ۰ تا ۱ */
  peaks: number[]
  duration: number
}

const BARS = 36

/** پیش از رسیدنِ صدا (یا در مرورگری که نمی‌خواندش): موجی ثابت از خودِ نشانی، تا با هر رندر نلرزد */
export function fallbackPeaks(seed: string): number[] {
  let hash = 7
  for (const char of seed) hash = (hash * 31 + (char.codePointAt(0) ?? 0)) >>> 0

  return Array.from({ length: BARS }, (_, index) => {
    hash = (hash * 1103515245 + 12345) >>> 0
    const wave = 0.35 + 0.3 * Math.sin(index / 2.7)
    return Math.min(1, Math.max(0.05, wave * (0.5 + ((hash >>> 16) & 1023) / 1023)))
  })
}

/** بلندترین نمونه‌ی هر بازه، نسبت به بلندترین نمونه‌ی کلِ صدا */
export function peaksOf(samples: Float32Array, bars = BARS): number[] {
  const step = Math.max(1, Math.floor(samples.length / bars))
  const peaks = Array.from({ length: bars }, (_, bar) => {
    let top = 0
    for (let i = bar * step; i < Math.min(samples.length, (bar + 1) * step); i += 1) {
      top = Math.max(top, Math.abs(samples[i]))
    }
    return top
  })
  const loudest = Math.max(...peaks)

  return loudest > 0 ? peaks.map((peak) => peak / loudest) : peaks
}

const known = new Map<string, Promise<VoiceShape | null>>()

/** همان فایلی که پخش می‌شود (سقفِ یک مگابایت)؛ هر نشانی یک بار */
export function decodeVoice(url: string): Promise<VoiceShape | null> {
  let shape = known.get(url)
  if (!shape) {
    shape = read(url)
    known.set(url, shape)
  }
  return shape
}

async function read(url: string): Promise<VoiceShape | null> {
  if (typeof OfflineAudioContext === 'undefined') return null
  try {
    const response = await fetch(url, { credentials: 'same-origin' })
    if (!response.ok) return null
    const audio = await new OfflineAudioContext(1, 1, 44100).decodeAudioData(
      await response.arrayBuffer(),
    )
    return { peaks: peaksOf(audio.getChannelData(0)), duration: audio.duration }
  } catch {
    // فایلی که این مرورگر نمی‌خواند؛ پخش‌کننده با موجِ ثابت کار می‌کند
    known.delete(url)
    return null
  }
}
