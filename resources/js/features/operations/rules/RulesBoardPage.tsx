import { useLayoutEffect, useRef, useState } from 'react'
import { motion } from 'framer-motion'
import { ChevronDown, Clock, Newspaper, Paperclip, Scale } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAuth } from '@/shared/stores/authStore'
import { FileGallery } from '../communityParts'
import { RulesHome } from '../SectionHomes'
import { PostCarousel } from './PostCarousel'
import { fetchRules, type RuleEntry, type RulesPageData, type WorkingHours } from './rulesData'

/** `/rules`: مدیر دو کارتِ سند را می‌بیند و واحد خودِ تابلو را */
export function RulesPage() {
  const { user } = useAuth()
  return user?.role === 'complex_admin' || user?.role === 'super_admin' ? (
    <RulesHome />
  ) : (
    <RulesBoard />
  )
}

export const RulesBoardPage = () => <RulesBoard back="/rules" />

/** زمینه‌های تیره‌ی بیلبورد (`.scene-board-*` در `app.css`)؛ متنِ سفید روی همه خوانا می‌ماند */
const BOARDS = 5

/**
 * تابلوی آیین‌نامه، یکی برای مدیر و واحد («جزئیات ۱»، بندِ ۱۱): ساعات کاری (فقط تجاری)، قوانین، پست‌ها — همان ترتیبِ صفحه‌ی
 * ایجاد. کارت‌های هر بخش هم‌اندازه‌اند و متن و فایلِ کامل با کلیک باز می‌شود.
 */
function RulesBoard({ back }: { back?: string }) {
  useDocumentTitle('آیین‌نامه و مقررات')
  const list = useInfiniteList<RuleEntry, RulesPageData>(
    queryKeys.rules.board(),
    (page, signal) => fetchRules(page, signal),
    (row) => row.id,
  )
  const { first } = list
  const empty = first && !first.hours && first.rules.length === 0 && list.rows.length === 0

  return (
    <div className="flex flex-col gap-8">
      <PageHeader
        title="آیین‌نامه و مقررات"
        text="قوانین و خبرهای مشترک همه ساکنان مجتمع."
        back={back}
      />

      {list.isLoading && <CardListSkeleton items={4} />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
      {empty && (
        <Card>
          <EmptyState message="هنوز چیزی منتشر نشده است." />
        </Card>
      )}

      {first?.hours && <HoursCard hours={first.hours} />}

      {first && first.rules.length > 0 && (
        <section aria-labelledby="rules-heading" className="flex flex-col gap-3">
          <Heading id="rules-heading" icon={Scale} text="قوانین" />
          {/* کارتِ باز فقط خودش بلند می‌شود؛ کنارش هم‌اندازه می‌ماند */}
          <ol className="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
            {first.rules.map((rule, index) => (
              <Billboard key={rule.id} rule={rule} index={index} />
            ))}
          </ol>
        </section>
      )}

      {list.rows.length > 0 && (
        <section aria-labelledby="posts-heading" className="flex flex-col gap-3">
          <Heading id="posts-heading" icon={Newspaper} text="پست‌ها" />
          <PostCarousel posts={list.rows} total={list.total} sentinel={list.sentinel} />
        </section>
      )}
    </div>
  )
}

function Heading({ id, icon: Icon, text }: { id: string; icon: typeof Scale; text: string }) {
  return (
    <h2
      id={id}
      className="flex items-center gap-2 text-body font-extrabold"
      style={{ color: 'var(--text-primary)' }}
    >
      <Icon size={18} style={{ color: 'var(--color-brand-600)' }} />
      {text}
    </h2>
  )
}

/** ارتفاعِ یکسانِ همه‌ی کارت‌های قانون تا وقتی بسته‌اند */
const CLOSED_HEIGHT = 232

function Billboard({ rule, index }: { rule: RuleEntry; index: number }) {
  const [open, setOpen] = useState(false)
  const text = useRef<HTMLSpanElement>(null)
  const [clipped, setClipped] = useState(false)
  const panel = `rule-${rule.id}`

  // «نمایش کامل» فقط وقتی چیزی پنهان است: متنِ بریده یا فایل
  useLayoutEffect(() => {
    const node = text.current
    if (!node || open) return
    const measure = () => setClipped(node.scrollHeight > node.clientHeight + 1)
    measure()
    const observer = new ResizeObserver(measure)
    observer.observe(node)
    return () => observer.disconnect()
  }, [open, rule.body])
  const expandable = clipped || rule.files.length > 0

  return (
    <motion.li
      initial={{ opacity: 0, y: 28 }}
      whileInView={{ opacity: 1, y: 0 }}
      viewport={{ once: true, margin: '-40px' }}
      transition={{ duration: 0.5, delay: (index % 3) * 0.08, ease: [0.22, 1, 0.36, 1] }}
    >
      <motion.div
        initial={false}
        animate={{ height: open ? 'auto' : CLOSED_HEIGHT }}
        transition={{ duration: 0.4, ease: [0.22, 1, 0.36, 1] }}
        style={{ minHeight: CLOSED_HEIGHT }}
        className={`card-lift scene scene-board-${(index % BOARDS) + 1} relative overflow-hidden rounded-3xl text-white shadow-lg`}
      >
        <span
          aria-hidden
          className="absolute -left-10 -top-14 h-44 w-44 rounded-full bg-white/10"
        />
        <span
          aria-hidden
          className="absolute bottom-0 left-4 text-[6.5rem] font-black leading-none text-white/10"
        >
          {formatNumber(index + 1)}
        </span>
        <button
          type="button"
          aria-expanded={open}
          aria-controls={panel}
          disabled={!expandable}
          onClick={() => setOpen((current) => !current)}
          className="relative flex w-full flex-col p-5 text-start disabled:cursor-default"
          style={open ? undefined : { height: CLOSED_HEIGHT }}
        >
          <span aria-hidden className="mb-3 h-1 w-12 shrink-0 rounded-full bg-white/70" />
          <span
            role="heading"
            aria-level={3}
            className={`text-reading font-extrabold leading-8 ${open ? '' : 'line-clamp-1'}`}
          >
            {rule.title}
          </span>
          <span
            ref={text}
            className={`mt-1.5 whitespace-pre-line text-body leading-7 text-white/90 ${open ? '' : 'line-clamp-3'}`}
          >
            {rule.body}
          </span>
          {expandable && (
            <span className="mt-auto flex items-center gap-3 pt-3 text-small font-bold text-white/85">
              <span className="flex items-center gap-1">
                {open ? 'نمایش کمتر' : 'نمایش کامل'}
                <ChevronDown
                  size={15}
                  className={`transition-transform duration-300 ${open ? 'rotate-180' : ''}`}
                />
              </span>
              {rule.files.length > 0 && (
                <span className="flex items-center gap-1 font-semibold">
                  <Paperclip size={13} />
                  {`${formatNumber(rule.files.length)} فایل`}
                </span>
              )}
            </span>
          )}
        </button>
        <div id={panel}>
          {open && rule.files.length > 0 && (
            <div className="relative px-5 pb-5">
              <FileGallery files={rule.files} />
            </div>
          )}
        </div>
      </motion.div>
    </motion.li>
  )
}

function HoursCard({ hours }: { hours: WorkingHours }) {
  return (
    <section aria-labelledby="hours-heading" className="flex flex-col gap-3">
      <Heading id="hours-heading" icon={Clock} text="ساعات کاری مجتمع" />
      <ul className="grid grid-cols-2 gap-2.5 sm:grid-cols-4 lg:grid-cols-7">
        {hours.days.map((day, index) => (
          <motion.li
            key={day.day}
            initial={{ opacity: 0, y: 14 }}
            whileInView={{ opacity: 1, y: 0 }}
            viewport={{ once: true }}
            transition={{ duration: 0.35, delay: index * 0.05 }}
            className="card-lift flex flex-col items-center gap-1 rounded-2xl border px-2 py-4 text-center"
            style={{
              borderColor: day.from ? 'var(--color-brand-500)' : 'var(--border-subtle)',
              backgroundColor: day.from ? 'var(--surface-base)' : 'var(--surface-sunken)',
            }}
          >
            <strong className="text-small" style={{ color: 'var(--text-primary)' }}>
              {day.label}
            </strong>
            <span
              className="text-small tabular-nums"
              style={{ color: day.from ? 'var(--color-brand-600)' : 'var(--text-tertiary)' }}
            >
              {day.from ? toPersianDigits(`${day.from} تا ${day.to}`) : 'تعطیل'}
            </span>
          </motion.li>
        ))}
      </ul>
      {hours.note && (
        <p className="text-small leading-7" style={{ color: 'var(--text-secondary)' }}>
          {hours.note}
        </p>
      )}
    </section>
  )
}
