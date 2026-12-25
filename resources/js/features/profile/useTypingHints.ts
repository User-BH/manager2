import { useRef, useState } from 'react'
import { type FilterResult } from '@/shared/lib/inputFilters'
import { filtered } from '@/shared/lib/formFilters'

interface Registration {
  onChange: (event: { target: HTMLInputElement; type?: string }) => Promise<void | boolean>
}

const HINT_MS = 2600

/**
 * «فقط زیر ورودی نوشته نشود؛ تایپ هم نشود» («جزئیات ۱»، بندِ ۲۳): نویسه‌ی نامجاز همان لحظه پاک می‌شود و دلیلش چند ثانیه زیرِ همان
 * ورودی می‌ماند. خطای خودِ فرم همیشه مقدم است.
 */
export function useTypingHints() {
  const [hint, setHint] = useState<{ name: string; text: string } | null>(null)
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null)

  const show = (name: string, text: string | null) => {
    if (timer.current) clearTimeout(timer.current)
    if (text === null) {
      setHint((current) => (current?.name === name ? null : current))
      return
    }
    setHint({ name, text })
    timer.current = setTimeout(() => setHint(null), HINT_MS)
  }

  return {
    /** خروجیِ `register(name)` با پالایه‌ی تایپ */
    limit: <R extends Registration>(
      name: string,
      filter: (value: string) => FilterResult,
      registered: R,
    ): R => ({
      ...registered,
      onChange: filtered(filter, registered.onChange, (text) => show(name, text)),
    }),
    hintFor: (name: string) => (hint?.name === name ? hint.text : undefined),
  }
}
