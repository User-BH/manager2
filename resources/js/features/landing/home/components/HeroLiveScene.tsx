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
  Pause,
  Phone,
  Play,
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
import { unitEvents, type Topic } from '../scene/unitEvents'
import { useBuildingTurn } from './useBuildingTurn'
import { useHeroScene } from './useHeroScene'
import './heroLiveScene.css'

/**
 * «چراغِ خانه‌ها»: ساختمانِ سه‌بعدیِ ساکنا در هیرو.
 *
 * ساختمان با ماوس یا انگشت از همه طرف می‌چرخد و هر پنجره‌اش حرفِ خودش را درباره‌ی یکی از امکاناتِ ساکنا دارد. پیش از آن سه اتفاق
 * خودکار می‌آید (شارژ، آسانسور، اطلاعیه) و چراغِ همه‌ی خانه‌ها روشن می‌شود.
 *
 * عکسِ پوستر در خودِ `HeroSection` است و از همین صحنه گرفته شده؛ three تنها پس از آرام گرفتنِ صفحه می‌آید و رویش می‌نشیند. بی
 * WebGL یا با اینترنتِ قطع، عکس می‌ماند و لمس هم همان متن‌ها را نشان می‌دهد.
 */

interface Moment {
  /** با هر اتفاق عوض می‌شود تا حرکتِ کارت از نو اجرا شود */
  id: number
  unit?: number
  icon: LucideIcon
  title: string
  note: string
}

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

/** متنش «شارژ واحد … پرداخت شد» است و در نمای روبه‌رو دیده می‌شود */
const FIRST_UNIT = 2
/** پس از دورِ معرفی */
const STORY_START = 4900

const momentOf = (id: number, unit: number): Moment => {
  const { topic, title, note } = unitEvents[unit - 1]
  const number = toPersianDigits(unit)
  return {
    id,
    unit,
    icon: icons[topic],
    title: title.replace('#', number),
    note: note.replace('#', number),
  }
}

const elevatorMoment: Moment = {
  id: 2,
  icon: ClipboardList,
  title: 'خرابی آسانسور برطرف شد',
  note: 'از ثبت تا نتیجه، با شماره‌ی پیگیری',
}

const noticeMoment: Moment = {
  id: 3,
  icon: Bell,
  title: 'اطلاعیه‌ی جدید برای همه‌ی ساکنین',
  note: 'یک بار بنویسید، به همه می‌رسد',
}

export default function HeroLiveScene() {
  const reduced = useMediaQuery('(prefers-reduced-motion: reduce)')
  const { rootRef, canvasRef, sceneRef, stage, seen } = useHeroScene(reduced)
  const [moment, setMoment] = useState<Moment | null>(null)
  const [lit, setLit] = useState<ReadonlySet<number>>(new Set())
  const [allLit, setAllLit] = useState(false)
  const [touches, setTouches] = useState(0)
  const [paused, setPaused] = useState(false)

  const { stageRef, draggedRef, turned, setTurned, handlers } = useBuildingTurn(sceneRef)

  const touched = touches > 0
  const ready = stage !== 'loading'
  const everyone = ready && (allLit || reduced)

  useEffect(() => {
    if (!ready || !seen || touched || reduced) return
    const scene = sceneRef.current
    const start = scene && stage === 'live' ? STORY_START : 900
    if (!turned) scene?.intro()
    const steps = [
      window.setTimeout(() => {
        setLit(new Set([FIRST_UNIT]))
        setMoment(momentOf(1, FIRST_UNIT))
      }, start),
      window.setTimeout(() => {
        scene?.cabin(true)
        setMoment(elevatorMoment)
      }, start + 3400),
      window.setTimeout(() => {
        scene?.sweep()
        setMoment(noticeMoment)
      }, start + 7100),
      window.setTimeout(() => setAllLit(true), start + 7700),
    ]
    return () => steps.forEach((step) => window.clearTimeout(step))
    // چرخاندن داستان را از نو شروع نمی‌کند
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ready, seen, touched, reduced, stage])

  const selected = moment?.unit ?? null
  useEffect(() => {
    const scene = sceneRef.current
    scene?.light(everyone ? 'all' : lit)
    if (reduced) scene?.cabin(true)
  }, [sceneRef, lit, everyone, reduced, stage])
  useEffect(() => {
    sceneRef.current?.select(selected)
  }, [sceneRef, selected, stage])
  useEffect(() => {
    sceneRef.current?.spin((everyone || touched) && !paused)
  }, [sceneRef, everyone, touched, paused, stage])

  const show = (unit: number) => {
    setLit((current) => new Set(current).add(unit))
    setMoment(momentOf(10 + touches, unit))
    setTouches(touches + 1)
  }

  const onPress = (event: MouseEvent<HTMLButtonElement>) => {
    // رها کردنِ ماوس پس از چرخاندن، کلیک نیست
    if (draggedRef.current && event.detail !== 0) return
    const box = stageRef.current?.getBoundingClientRect()
    const scene = sceneRef.current
    // صفحه‌کلید و صفحه‌خوان نقطه‌ی لمس ندارند: هر بار یک واحدِ دیگر، و ساختمان خودش به همان سمت می‌چرخد
    if (event.detail === 0 || !box?.width || !scene) {
      const unit = ((FIRST_UNIT + touches * 17) % units.length) + 1
      scene?.face(unit)
      show(unit)
      return
    }
    show(scene.pick((event.clientX - box.left) / box.width, (event.clientY - box.top) / box.height))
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

  const current = moment ?? (reduced && ready ? noticeMoment : null)
  const Icon = current?.icon
  const live = stage === 'live'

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
        {everyone && (!touched || !turned) && (
          <span className="hero-live-hint" aria-hidden="true">
            {live && !turned ? 'بچرخانید و روی پنجره‌ها بزنید' : 'روی پنجره‌ها بزنید'}
          </span>
        )}
      </button>

      {live && !reduced && (everyone || touched) && (
        <button
          type="button"
          className="hero-live-pause"
          aria-label={paused ? 'ادامه‌ی چرخش خودکار ساختمان' : 'توقف چرخش خودکار ساختمان'}
          onClick={() => setPaused(!paused)}
        >
          {paused ? <Play size={15} aria-hidden="true" /> : <Pause size={15} aria-hidden="true" />}
        </button>
      )}

      {/* اتفاق‌های خودکار برای صفحه‌خوان اعلام نمی‌شوند؛ فقط پاسخِ لمسِ خودِ کاربر */}
      <div aria-live={touched ? 'polite' : 'off'}>
        {current && Icon && (
          <div key={current.id} className="hero-live-card" data-unit={current.unit} dir="rtl">
            <span className="hero-live-icon">
              <Icon size={18} aria-hidden="true" />
            </span>
            <span>
              <span className="hero-live-title">{current.title}</span>
              <span className="hero-live-note">{current.note}</span>
            </span>
          </div>
        )}
      </div>
    </div>
  )
}
