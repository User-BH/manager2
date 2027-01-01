import { useEffect, useState } from 'react'
import type { KeyboardEvent, MouseEvent } from 'react'
import {
  Bell,
  Building2,
  ChartColumn,
  CircleCheck,
  ClipboardList,
  FileText,
  LayoutDashboard,
  Lock,
  Megaphone,
  MessageCircle,
  Phone,
  Receipt,
  ShieldCheck,
  Smartphone,
  Sparkles,
  TriangleAlert,
  UserPlus,
  UsersRound,
  Wallet,
  type LucideIcon,
} from 'lucide-react'
import { useMediaQuery } from '@/shared/hooks'
import { toPersianDigits } from '@/shared/lib/format'
import { units } from '../scene/layout'
import { REST, paneUnder, rayAt } from '../scene/pick'
import { unitEvents, type Topic } from '../scene/unitEvents'
import { useBuildingTurn } from './useBuildingTurn'
import { useHeroScene } from './useHeroScene'
import './heroLiveScene.css'

/**
 * ساختمانِ سه‌بعدیِ ساکنا در هیرو.
 *
 * همیشه آرام می‌چرخد و با ماوس یا انگشت به هر طرف می‌رود. هر پنجره حرفِ خودش را درباره‌ی یکی از امکاناتِ ساکنا دارد؛ متن فقط با
 * زدنِ خودِ پنجره می‌آید و پس از چند ثانیه می‌رود. زدنِ لوگوی شیشه‌ایِ بام فشفشه پرتاب می‌کند.
 *
 * عکسِ پوستر در خودِ `HeroSection` است و از همین صحنه گرفته شده؛ three تنها پس از آرام گرفتنِ صفحه می‌آید و رویش می‌نشیند. بی
 * WebGL عکس می‌ماند و پنجره‌هایش باز هم جواب می‌دهند.
 */

/** متن و قابِ طلایی پس از این مدت خودشان می‌روند؛ پویانماییِ کارت در CSS هم همین‌قدر است */
const SHOWN_MS = 5000
/** ارفاقِ دورِ قابِ پنجره به متر؛ پنجره‌ها روی موبایل از انگشت باریک‌ترند */
const SLACK = { mouse: 0.08, touch: 0.32 }

const icons: Record<Topic, LucideIcon> = {
  bill: Receipt,
  pay: Wallet,
  report: ChartColumn,
  service: ClipboardList,
  guard: ShieldCheck,
  issue: TriangleAlert,
  chat: MessageCircle,
  vote: CircleCheck,
  booking: CircleCheck,
  calendar: Bell,
  assistant: Sparkles,
  ads: Megaphone,
  money: ChartColumn,
  contract: FileText,
  unit: Building2,
  invite: UserPlus,
  notice: Bell,
  sms: Smartphone,
  team: UsersRound,
  security: Lock,
  rules: FileText,
  phone: Phone,
  panel: LayoutDashboard,
}

const textOf = (unit: number) => {
  const { topic, title, note } = unitEvents[unit - 1]
  const number = toPersianDigits(unit)
  return { Icon: icons[topic], title: title.replace('#', number), note: note.replace('#', number) }
}

export default function HeroLiveScene() {
  const reduced = useMediaQuery('(prefers-reduced-motion: reduce)')
  const { rootRef, canvasRef, sceneRef, stage } = useHeroScene(reduced)
  const { stageRef, draggedRef, turned, setTurned, handlers } = useBuildingTurn(sceneRef)
  /** `id` با هر زدن عوض می‌شود تا زدنِ دوباره‌ی همان پنجره هم پنج ثانیه‌ی تازه بگیرد */
  const [picked, setPicked] = useState<{ id: number; unit: number } | null>(null)
  const [touches, setTouches] = useState(0)

  useEffect(() => {
    sceneRef.current?.select(picked?.unit ?? null)
    if (!picked) return
    const timer = window.setTimeout(() => setPicked(null), SHOWN_MS)
    return () => window.clearTimeout(timer)
  }, [sceneRef, picked])

  const show = (unit: number) => {
    setPicked({ id: touches, unit })
    setTouches(touches + 1)
  }

  const onPress = (event: MouseEvent<HTMLButtonElement>) => {
    const scene = sceneRef.current
    // صفحه‌کلید و صفحه‌خوان نقطه‌ی لمس ندارند: هر بار یک واحدِ دیگر، و ساختمان خودش به همان سمت می‌چرخد
    if (event.detail === 0) {
      const unit = ((touches * 17 + 2) % units.length) + 1
      scene?.face(unit)
      show(unit)
      return
    }
    // رها کردنِ ماوس پس از چرخاندن، کلیک نیست
    const box = stageRef.current?.getBoundingClientRect()
    if (draggedRef.current || !box?.width) return
    const x = (event.clientX - box.left) / box.width
    const y = (event.clientY - box.top) / box.height
    const finger = (event.nativeEvent as globalThis.PointerEvent).pointerType === 'touch'
    const slack = finger ? SLACK.touch : SLACK.mouse

    if (stage !== 'live' || !scene) {
      const pane = paneUnder(rayAt(REST, x, y, box.width / box.height), slack)
      if (pane) show(pane.unit)
      return
    }
    const hit = scene.pick(x, y, slack)
    if (hit?.kind === 'logo') {
      scene.celebrate()
      setTouches(touches + 1)
    }
    if (hit?.kind === 'unit') show(hit.unit)
  }

  const onKeyDown = (event: KeyboardEvent<HTMLButtonElement>) => {
    const step = {
      ArrowLeft: [-70, 0],
      ArrowRight: [70, 0],
      ArrowUp: [0, -50],
      ArrowDown: [0, 50],
    }[event.key]
    if (!step || !sceneRef.current) return
    event.preventDefault()
    sceneRef.current.drag(step[0], step[1])
    sceneRef.current.release()
    setTurned(true)
  }

  const text = picked && textOf(picked.unit)

  return (
    <div ref={rootRef} className="hero-live" data-stage={stage}>
      <button
        ref={stageRef}
        type="button"
        className="hero-live-stage"
        aria-label="ساختمان ساکنا؛ برای دیدن اتفاق یکی از واحدها بزنید و با جهت‌نماها بچرخانید"
        onClick={onPress}
        onKeyDown={onKeyDown}
        {...handlers}
        onContextMenu={(event) => event.preventDefault()}
      >
        <canvas ref={canvasRef} className="hero-live-canvas" aria-hidden="true" />
        {stage !== 'loading' && !touches && !turned && (
          <span className="hero-live-hint" aria-hidden="true">
            {stage === 'live' ? 'بچرخانید؛ روی پنجره یا لوگو بزنید' : 'روی پنجره‌ها بزنید'}
          </span>
        )}
      </button>

      <div aria-live="polite">
        {picked && text && (
          <div key={picked.id} className="hero-live-card" data-unit={picked.unit} dir="rtl">
            <span className="hero-live-icon">
              <text.Icon size={18} aria-hidden="true" />
            </span>
            <span>
              <span className="hero-live-title">{text.title}</span>
              <span className="hero-live-note">{text.note}</span>
            </span>
          </div>
        )}
      </div>
    </div>
  )
}
