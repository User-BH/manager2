import { useCallback, useEffect, useRef, useState } from 'react'
import { Navigate } from 'react-router-dom'
import { Building2, CheckCircle2, Loader2 } from 'lucide-react'
import { AuthScreen } from './components/AuthScreen'
import { forgetJoinCode, joinCode, joiningComplex, rememberJoining } from './joinCode'
import { api, ApiError } from '@/shared/lib/api'
import { useDocumentTitle } from '@/shared/hooks'
import type { CurrentUser } from '@/shared/types'

type Mode = 'request' | 'direct'

type State =
  | { kind: 'loading' }
  | { kind: 'invalid' }
  | { kind: 'guest' }
  | { kind: 'ready'; complexName: string; mode: Mode }
  | { kind: 'sent'; message: string }

/**
 * ورود با QR یا لینکِ دعوت (مرحلهٔ ۱۰ · فاز ۵؛ از ۱۶/۶ طبقِ سندِ مدیر):
 *
 *   مهمان        مستقیم به ثبت‌نام (یا با یک کلیک ورود) می‌رود و پس از آن **خودکار** ادامه می‌دهد؛
 *   واردشده      یک دکمه می‌بیند: باز کردنِ یک پیوند به‌تنهایی نباید نام و شماره‌اش را به مجتمعی بدهد که نمی‌شناسد.
 *
 * QR (`request`) درخواست می‌فرستد و تا تأییدِ مدیر عضویتی نیست؛ لینک (`direct`) همان لحظه عضو می‌کند. کدام است را سرور
 * می‌گوید و خودش دوباره می‌سنجد.
 */
export function JoinPage() {
  useDocumentTitle('عضویت در مجتمع')

  const [code] = useState(joinCode)
  const [resuming] = useState(() => joiningComplex() !== '')
  const [state, setState] = useState<State>(() =>
    code ? { kind: 'loading' } : { kind: 'invalid' },
  )
  const [sending, setSending] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const started = useRef(false)

  const send = useCallback(
    async (mode: Mode) => {
      setSending(true)
      setError(null)

      try {
        const { message } = await api<{ message: string }>(
          mode === 'direct' ? '/join-link/enter' : '/join-requests',
          { method: 'POST', body: { code } },
        )
        forgetJoinCode()
        if (mode === 'direct') window.location.replace('/dashboard')
        else setState({ kind: 'sent', message })
      } catch (err) {
        setError(err instanceof ApiError ? err.message : 'ارتباط با سرور برقرار نشد.')
      } finally {
        setSending(false)
      }
    },
    [code],
  )

  useEffect(() => {
    if (!code) {
      forgetJoinCode()
      return
    }

    const controller = new AbortController()

    Promise.all([
      api<{ complexName: string; mode: Mode }>('/join-link/preview', {
        method: 'POST',
        body: { code },
        signal: controller.signal,
      }),
      api<{ user: CurrentUser | null }>('/me', { signal: controller.signal }),
    ])
      .then(([{ complexName, mode }, me]) => {
        if (me.user === null) {
          rememberJoining(complexName)
          setState({ kind: 'guest' })
          return
        }
        setState({ kind: 'ready', complexName, mode })
        // همین حالا از ثبت‌نام یا ورودِ همین مسیر برگشته: سند «بلافاصله و خودکار» می‌خواهد
        if (resuming && !started.current) {
          started.current = true
          void send(mode)
        }
      })
      .catch(() => {
        if (controller.signal.aborted) return
        forgetJoinCode()
        setState({ kind: 'invalid' })
      })

    return () => controller.abort()
  }, [code, resuming, send])

  if (state.kind === 'guest') return <Navigate to="/auth?tab=register" replace />

  if (state.kind === 'loading') {
    return (
      <AuthScreen title="عضویت در مجتمع">
        <p
          className="flex items-center justify-center gap-2 text-sm"
          style={{ color: 'var(--text-secondary)' }}
        >
          <Loader2 size={16} className="animate-spin" />
          در حال بررسی…
        </p>
      </AuthScreen>
    )
  }

  if (state.kind === 'invalid') {
    return (
      <AuthScreen
        title="این دعوت معتبر نیست"
        subtitle="شاید مدیر مجتمع آن را عوض یا غیرفعال کرده باشد. از او QR یا لینک جدید بخواهید."
      >
        <a
          href="/dashboard"
          className="block rounded-xl py-3 text-center text-sm font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          رفتن به ساکنا
        </a>
      </AuthScreen>
    )
  }

  if (state.kind === 'sent') {
    return (
      <AuthScreen title="درخواست فرستاده شد" subtitle={state.message}>
        <p
          className="mb-4 flex items-start gap-2 rounded-xl px-3 py-2.5 text-xs leading-6"
          style={{ backgroundColor: 'var(--surface-sunken)', color: 'var(--text-secondary)' }}
        >
          <CheckCircle2
            size={15}
            className="mt-1 shrink-0"
            style={{ color: 'var(--state-success)' }}
          />
          وقتی مدیر درخواستتان را تأیید کند، عضو مجتمع می‌شوید و داشبورد واحدتان باز می‌شود.
        </p>
        <a
          href="/dashboard"
          className="block rounded-xl py-3 text-center text-sm font-bold text-white"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          رفتن به داشبورد
        </a>
      </AuthScreen>
    )
  }

  return (
    <AuthScreen
      title="عضویت در مجتمع"
      subtitle={
        state.mode === 'direct'
          ? 'با این لینک همین حالا عضو مجتمع می‌شوید. مدیر نام و شماره‌ی شما را می‌بیند.'
          : 'درخواست شما همراه با نام و شماره‌تان برای مدیر مجتمع فرستاده می‌شود تا تأییدش کند.'
      }
    >
      <div
        className="mb-5 flex items-start gap-3 rounded-2xl border p-4"
        style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-sunken)' }}
      >
        <Building2
          size={18}
          className="mt-0.5 shrink-0"
          style={{ color: 'var(--color-brand-500)' }}
        />
        <p className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
          {state.complexName}
        </p>
      </div>

      {error && (
        <p
          role="alert"
          className="mb-3 text-center text-xs"
          style={{ color: 'var(--color-danger)' }}
        >
          {error}
        </p>
      )}

      <div className="flex flex-col gap-2">
        <button
          type="button"
          onClick={() => void send(state.mode)}
          disabled={sending}
          className="flex items-center justify-center gap-2 rounded-xl py-3 text-sm font-bold text-white disabled:opacity-60"
          style={{ backgroundColor: 'var(--color-brand-500)' }}
        >
          {sending && <Loader2 size={15} className="animate-spin" />}
          {state.mode === 'direct' ? 'ورود به مجتمع' : 'ارسال درخواست عضویت'}
        </button>
        <a
          href="/dashboard"
          onClick={() => forgetJoinCode()}
          className="block rounded-xl border py-3 text-center text-sm font-semibold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-primary)' }}
        >
          فعلاً نه
        </a>
      </div>
    </AuthScreen>
  )
}
