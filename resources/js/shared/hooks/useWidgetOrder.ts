import { useEffect, useRef } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { api } from '@/shared/lib/api'
import { alertError } from '@/shared/lib/alert'
import { queryKeys } from '@/shared/lib/queryKeys'

const SETTLE_MS = 500

/**
 * ذخیره‌ی خودکارِ چینشِ کارت‌ها («جزئیات ۱»، بندِ ۱): صفحه همان لحظه جابه‌جا شده است؛ چند جابه‌جاییِ پشتِ‌هم یک درخواست می‌شود و اگر
 * ذخیره نشد، چینشِ سرور برمی‌گردد. نمای پنهان جای خودش را در سرور نگه می‌دارد (`DashboardPreferences::reorder`).
 */
export function useWidgetOrder<T extends { widgets: string[] }>(queryKey: readonly unknown[]) {
  const client = useQueryClient()
  const waiting = useRef<{ timer: number; send: () => void } | null>(null)

  // رفتن از صفحه پیش از پایانِ مکث، چینش را گم نمی‌کند
  useEffect(
    () => () => {
      if (waiting.current) waiting.current.send()
    },
    [],
  )

  return (keys: string[]) => {
    client.setQueryData<T>(queryKey, (current) => {
      if (!current) return current
      const rest = current.widgets.filter((key) => !keys.includes(key))
      return { ...current, widgets: [...keys, ...rest] }
    })
    const send = () => {
      if (waiting.current) clearTimeout(waiting.current.timer)
      waiting.current = null
      api('/dashboard/preferences/order', { method: 'PUT', body: { widgets: keys } })
        .then(() => client.removeQueries({ queryKey: queryKeys.dashboardPreferences() }))
        .catch((error: unknown) => {
          alertError(error, 'چینش کارت‌ها ذخیره نشد.')
          void client.invalidateQueries({ queryKey })
        })
    }
    if (waiting.current) clearTimeout(waiting.current.timer)
    waiting.current = { timer: window.setTimeout(send, SETTLE_MS), send }
  }
}
