import { useId, useState, type ReactNode } from 'react'
import { motion, useReducedMotion } from 'framer-motion'
import { useSearchParams } from 'react-router-dom'
import { ArrowLeft, ChevronDown, PlayCircle } from 'lucide-react'
import {
  AFTER_JOIN,
  GUIDE_FAQ,
  GUIDE_VIDEOS,
  MANAGER_STEPS,
  MEMBER_METHODS,
  type GuideStep,
  type GuideVideoSource,
} from './guideContent'
import { toPersianDigits } from '@/shared/lib/format'

type GuidePath = 'manager' | 'member'

/**
 * بخشِ «راهنما» ِ داشبوردِ ثبت‌نامِ اولیه (۱۵/۲؛ سندِ داشبوردِ اولیه ۳ تا ۶).
 *
 * صفحه‌ی اصلی: معرفی، جای ویدئوی Demo، انتخابِ مسیر با دو کارت و پرسش‌های پرتکرار. هر مسیر صفحه‌ی خودش را در همان ناحیه‌ی
 * اصلی دارد (`?guide=manager|member`)؛ «بازگشت» و دکمه‌ی بازگشتِ مرورگر هر دو به صفحه‌ی اصلی می‌برند.
 *
 * ⚠️ فقط آیکون‌هایی که پروژه از قبل دارد: آیکونِ تازه به `vendor-icons` می‌رود که در همه‌ی صفحه‌ها بار می‌شود.
 */
export function RegistrantGuide() {
  const [params, setParams] = useSearchParams()
  const raw = params.get('guide')
  const path: GuidePath | null = raw === 'manager' || raw === 'member' ? raw : null
  const open = (next: GuidePath | null) => {
    setParams(next ? { guide: next } : {})
    window.scrollTo({ top: 0 })
  }

  return (
    <section aria-label="راهنما" className="flex flex-col gap-5">
      {path === null ? (
        <GuideHome onPick={open} />
      ) : (
        <GuidePathPage path={path} onBack={() => open(null)} />
      )}
    </section>
  )
}

/* ── صفحه‌ی اصلی ────────────────────────────────────────────────────────── */

function GuideHome({ onPick }: { onPick: (path: GuidePath) => void }) {
  return (
    <>
      <p className="text-body leading-7" style={{ color: 'var(--text-secondary)' }}>
        ساکنا برای مدیریتِ مجتمع و ارتباطِ مدیران، مالکان و مستأجران ساخته شده: شارژ و قبض، پرداخت،
        اطلاعیه‌ها، پیام‌رسان و درخواست‌ها در یک جا. بسته به جایگاهِ خودتان یکی از دو مسیرِ زیر را
        انتخاب کنید.
      </p>

      <GuideVideo src={GUIDE_VIDEOS.demo} label="ویدئوی معرفیِ ساکنا" />

      <p className="text-sm font-bold leading-7" style={{ color: 'var(--text-primary)' }}>
        برای شروع، مشخص کنید قصد دارید مدیرِ یک مجتمع باشید یا به‌عنوانِ عضو وارد یک مجتمع شوید.
      </p>

      <div className="grid gap-4 sm:grid-cols-2">
        <PathCard
          title="مدیریت مجتمع"
          body="برای کسی که می‌خواهد مجتمعش را در ساکنا بسازد و اداره کند."
          figure={<ManagerFigure />}
          onClick={() => onPick('manager')}
        />
        <PathCard
          title="عضویت در مجتمع"
          body="برای مالک یا مستأجری که می‌خواهد به مجتمعِ موجود بپیوندد."
          figure={<MemberFigure />}
          onClick={() => onPick('member')}
        />
      </div>

      <div className="flex flex-col gap-2">
        <h2 className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
          پرسش‌های پرتکرار
        </h2>
        {GUIDE_FAQ.map((item) => (
          <Accordion key={item.title} title={item.title}>
            {item.body}
          </Accordion>
        ))}
      </div>
    </>
  )
}

/** کارتِ بزرگِ انتخابِ مسیر (سند ۳.۳): تصویر، عنوان و توضیح یک دکمه‌اند */
function PathCard({
  title,
  body,
  figure,
  onClick,
}: {
  title: string
  body: string
  figure: ReactNode
  onClick: () => void
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      className="group flex flex-col items-center gap-3 rounded-3xl p-5 text-center shadow-sm transition duration-200 hover:-translate-y-1 hover:shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 active:scale-[0.98] motion-reduce:transition-none motion-reduce:hover:translate-y-0 motion-reduce:active:scale-100"
      style={GRADIENT_CARD}
    >
      <span className="transition-transform duration-200 group-hover:scale-105 motion-reduce:group-hover:scale-100">
        {figure}
      </span>
      <span className="text-base font-extrabold" style={{ color: 'var(--text-primary)' }}>
        {title}
      </span>
      <span className="text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
        {body}
      </span>
    </button>
  )
}

/* ── صفحه‌ی هر مسیر ─────────────────────────────────────────────────────── */

function GuidePathPage({ path, onBack }: { path: GuidePath; onBack: () => void }) {
  const manager = path === 'manager'

  return (
    <>
      <div className="flex items-center justify-between gap-3">
        <h2 className="text-base font-extrabold" style={{ color: 'var(--text-primary)' }}>
          {manager ? 'مسیرِ مدیریتِ مجتمع' : 'مسیرِ عضویت در مجتمع'}
        </h2>
        <button
          type="button"
          onClick={onBack}
          className="flex shrink-0 items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-bold"
          style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
        >
          بازگشت
          <ArrowLeft size={14} aria-hidden="true" />
        </button>
      </div>

      <GuideVideo
        src={manager ? GUIDE_VIDEOS.manager : GUIDE_VIDEOS.member}
        label={manager ? 'ویدئوی راهنمای مدیر' : 'ویدئوی راهنمای عضویت'}
      />

      {manager ? (
        <Steps label="مراحلِ مدیر شدن" steps={MANAGER_STEPS} />
      ) : (
        <>
          {MEMBER_METHODS.map((method, index) => (
            <div key={method.title} className="flex flex-col gap-2">
              <h3 className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
                {`روشِ ${['اول', 'دوم', 'سوم'][index]}: ${method.title}`}
              </h3>
              <p className="text-small" style={{ color: 'var(--text-tertiary)' }}>
                {method.note}
              </p>
              <Steps
                label={method.title}
                steps={method.steps.map((body) => ({ title: '', body }))}
              />
            </div>
          ))}
          <p
            className="rounded-2xl border border-dashed p-4 text-small leading-6"
            style={{ borderColor: 'var(--border-default)', color: 'var(--text-secondary)' }}
          >
            {AFTER_JOIN}
          </p>
        </>
      )}
    </>
  )
}

/**
 * مراحلِ شماره‌دار با نشانگرِ مسیر (سند ۴.۳): خطِ نقطه‌چینِ میانِ مراحل و ورودِ پلکانیِ کوتاه. با «کاهشِ حرکت» بی انیمیشن.
 */
function Steps({ label, steps }: { label: string; steps: GuideStep[] }) {
  const reduce = useReducedMotion()

  return (
    <ol aria-label={label} className="flex flex-col">
      {steps.map((step, index) => (
        <motion.li
          key={`${index}-${step.title}`}
          initial={reduce ? false : { opacity: 0, y: 6 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.2, delay: reduce ? 0 : Math.min(index, 8) * 0.04 }}
          className="relative flex gap-3 pb-4 last:pb-0"
        >
          {index < steps.length - 1 && (
            <span
              aria-hidden="true"
              className="absolute top-8 bottom-0 start-[15px] border-s-2 border-dotted"
              style={{ borderColor: 'var(--color-brand-500)' }}
            />
          )}
          <span
            className="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-extrabold text-white"
            style={{ backgroundColor: 'var(--color-brand-500)' }}
          >
            {toPersianDigits(index + 1)}
          </span>
          <span className="flex flex-col gap-0.5 pt-1">
            {step.title && (
              <span className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
                {step.title}
              </span>
            )}
            <span className="text-small leading-6" style={{ color: 'var(--text-secondary)' }}>
              {step.body}
            </span>
          </span>
        </motion.li>
      ))}
    </ol>
  )
}

/* ── ویدئو ──────────────────────────────────────────────────────────────── */

/**
 * جای ویدئو با نسبتِ ۱۶:۹ از پیش رزروشده (سند ۳.۲). ویدئوها هنوز نرسیده‌اند (`GUIDE_VIDEOS`)؛ تا آن موقع قابِ آرامِ
 * «به‌زودی»، نه پیوند به صفحه‌ی دیگر و نه پخش‌کننده‌ی خراب. با رسیدنِ فایل، کنترل‌های بومیِ مرورگر (پخش، صدا، تمام‌صفحه).
 */
function GuideVideo({ src, label }: { src: GuideVideoSource | null; label: string }) {
  return (
    <figure
      className="relative aspect-video w-full overflow-hidden rounded-3xl"
      style={GRADIENT_CARD}
    >
      {src ? (
        <video
          src={src.src}
          controls
          preload="metadata"
          playsInline
          aria-label={label}
          className="h-full w-full object-cover"
        >
          <track kind="captions" src={src.captions} srcLang="fa" label="فارسی" default />
        </video>
      ) : (
        <div
          role="img"
          aria-label={`${label} — به‌زودی`}
          className="flex h-full w-full flex-col items-center justify-center gap-2"
        >
          <PlayCircle size={52} aria-hidden="true" style={{ color: 'var(--color-brand-500)' }} />
          <span className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
            {label}
          </span>
          <span className="text-small" style={{ color: 'var(--text-tertiary)' }}>
            به‌زودی همین‌جا پخش می‌شود
          </span>
        </div>
      )}
    </figure>
  )
}

/* ── Accordion ─────────────────────────────────────────────────────────── */

/**
 * باز و بسته با ارتفاعِ نرم (`grid-template-rows` از ۰fr تا ۱fr؛ سند ۶). محتوای بسته `inert` است تا صفحه‌کلید و صفحه‌خوان
 * به آن نرسند؛ با «کاهشِ حرکت» بی انیمیشن.
 */
function Accordion({ title, children }: { title: string; children: ReactNode }) {
  const [open, setOpen] = useState(false)
  const id = useId()

  return (
    <div
      className="rounded-2xl border"
      style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
    >
      <button
        type="button"
        aria-expanded={open}
        aria-controls={id}
        onClick={() => setOpen((value) => !value)}
        className="flex w-full items-center gap-2 p-4 text-start text-sm font-semibold"
        style={{ color: 'var(--text-primary)' }}
      >
        <span className="flex-1">{title}</span>
        <ChevronDown
          size={16}
          aria-hidden="true"
          className={`transition-transform motion-reduce:transition-none ${open ? 'rotate-180' : ''}`}
          style={{ color: 'var(--text-tertiary)' }}
        />
      </button>
      <div
        id={id}
        role="region"
        aria-label={title}
        inert={!open}
        className={`grid transition-[grid-template-rows] duration-200 motion-reduce:transition-none ${open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'}`}
      >
        <div className="overflow-hidden">
          <p className="px-4 pb-4 text-small leading-7" style={{ color: 'var(--text-secondary)' }}>
            {children}
          </p>
        </div>
      </div>
    </div>
  )
}

/* ── تصویرسازی (ت-۴: موقت تا تصویرِ نهاییِ کارفرما) ─────────────────────── */

function ManagerFigure() {
  return (
    <svg width="140" height="120" viewBox="0 0 140 120" role="img" aria-label="مدیرِ مجتمع">
      <rect x="18" y="58" width="34" height="54" rx="4" fill="var(--color-brand-100)" />
      <rect x="24" y="66" width="8" height="8" rx="1" fill="var(--color-brand-300)" />
      <rect x="38" y="66" width="8" height="8" rx="1" fill="var(--color-brand-300)" />
      <rect x="24" y="80" width="8" height="8" rx="1" fill="var(--color-brand-300)" />
      <rect x="38" y="80" width="8" height="8" rx="1" fill="var(--color-brand-300)" />
      <circle
        cx="86"
        cy="36"
        r="15"
        fill="color-mix(in srgb, var(--color-accent-400) 45%, var(--surface-base))"
      />
      <path d="M71 32c2-12 26-14 30 0-8-4-22-4-30 0z" fill="var(--text-primary)" />
      <path d="M62 112c0-26 10-40 24-40s24 14 24 40z" fill="var(--color-brand-600)" />
      <path d="M80 72l6 10 6-10z" fill="var(--surface-base)" />
      <path d="M85 80h2l3 22-4 4-4-4z" fill="var(--color-accent-500)" />
      <rect
        x="100"
        y="80"
        width="20"
        height="26"
        rx="3"
        fill="var(--surface-base)"
        stroke="var(--color-brand-500)"
        strokeWidth="2"
      />
      <path d="M104 88h12M104 94h12M104 100h8" stroke="var(--color-brand-500)" strokeWidth="2" />
    </svg>
  )
}

function MemberFigure() {
  return (
    <svg width="140" height="120" viewBox="0 0 140 120" role="img" aria-label="عضوِ مجتمع">
      <path
        d="M90 62l22-18 22 18v50H90z"
        fill="color-mix(in srgb, var(--color-accent-400) 25%, var(--surface-base))"
      />
      <rect x="106" y="86" width="12" height="26" rx="2" fill="var(--color-accent-400)" />
      <circle
        cx="56"
        cy="36"
        r="15"
        fill="color-mix(in srgb, var(--color-accent-400) 45%, var(--surface-base))"
      />
      <path d="M41 33c1-13 29-15 30-1-9-5-21-4-30 1z" fill="var(--text-secondary)" />
      <path d="M32 112c0-26 10-40 24-40s24 14 24 40z" fill="var(--color-accent-500)" />
      <path d="M50 72c2 6 10 6 12 0" fill="none" stroke="var(--surface-base)" strokeWidth="2" />
      <path
        d="M78 96l14-8"
        stroke="var(--color-accent-500)"
        strokeWidth="6"
        strokeLinecap="round"
      />
    </svg>
  )
}

/** حاشیه و پس‌زمینه‌ی گرادیانی (سند ۳.۳ و ۱۴.۱)؛ همان ظاهرِ کارت‌های جادوی خریدِ پیشین، بی ماژولِ مشترکِ ریز */
const GRADIENT_CARD = {
  border: '2px solid transparent',
  background:
    'linear-gradient(160deg, color-mix(in srgb, var(--color-brand-500) 6%, var(--surface-raised)), var(--surface-raised)) padding-box, linear-gradient(135deg, var(--color-brand-500), var(--color-accent-500)) border-box',
} as const
