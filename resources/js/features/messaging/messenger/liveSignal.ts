import { useEffect, useRef } from 'react'

/** نشانیِ خبر و شماره‌ی تغییری که همین پاسخ تا آن‌جا را دارد (`App\Services\Messenger\LiveSignal`) */
export interface LiveState {
  channel: string
  version: string
}

/** فاصله‌ی پرسیدنِ شماره‌ی تغییر — فایلِ چند بایتی، بی لاراول و دیتابیس */
export const SIGNAL_INTERVAL = 1000

/** پس از این‌همه شکستِ پیاپی رها می‌شود؛ پرسشِ دوره‌ایِ خودِ صفحه کار را ادامه می‌دهد */
const MAX_FAILURES = 5

/**
 * پیامِ لحظه‌ای («جزئیات ۵»، بندِ ۱۲): تا صفحه دیده می‌شود، هر ثانیه می‌پرسد «چیزی عوض شد؟» و فقط با شماره‌ی تازه `onChange` را
 * صدا می‌زند. `onChange` همان خواندنِ همیشگی از API است و اجازه‌ها همان‌جا سنجیده می‌شوند.
 */
export function useLiveSignal(live: LiveState | null | undefined, onChange: () => void): void {
  const seen = useRef('')
  const handler = useRef(onChange)
  useEffect(() => {
    handler.current = onChange
  })

  const channel = live?.channel
  const version = live?.version ?? ''
  // پاسخِ API شماره‌ی خودش را دارد؛ خبری که همان پاسخ در بر دارد دوباره پرسیده نمی‌شود
  useEffect(() => {
    if (Number(version) > Number(seen.current)) seen.current = version
  }, [version])

  useEffect(() => {
    if (!channel) return
    let failures = 0
    let stopped = false
    let timer: ReturnType<typeof setTimeout> | undefined

    const ask = async () => {
      if (!document.hidden) {
        try {
          const response = await fetch(`/live.php?c=${channel}`, {
            cache: 'no-store',
            credentials: 'omit',
          })
          const next = response.ok ? (await response.text()).trim() : ''
          // پاسخِ دیگری جز عدد یعنی این سرور فایل را اجرا نمی‌کند
          if (!/^\d+$/.test(next)) throw new Error('live signal')
          failures = 0
          if (!stopped && Number(next) > Number(seen.current)) {
            seen.current = next
            handler.current()
          }
        } catch {
          failures += 1
        }
      }
      if (!stopped && failures < MAX_FAILURES) timer = setTimeout(() => void ask(), SIGNAL_INTERVAL)
    }
    timer = setTimeout(() => void ask(), SIGNAL_INTERVAL)

    return () => {
      stopped = true
      clearTimeout(timer)
    }
  }, [channel])
}
