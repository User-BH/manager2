import { useCallback, useState } from 'react'
import { motion } from 'framer-motion'
import { ChevronDown, Clock, Maximize2, Newspaper, Paperclip, Scale } from 'lucide-react'
import { Card, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { formatNumber, toPersianDigits } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAuth } from '@/shared/stores/authStore'
import { RulesHome } from '../SectionHomes'
import { EntryReader, type Reading } from './EntryReader'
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

/** قانون‌هایی که بی کلیک دیده می‌شوند؛ بقیه پشتِ یک دکمه‌اند («جزئیات ۲»، بندِ ۶) */
const RULES_SHOWN = 6

/**
 * تابلوی آیین‌نامه، یکی برای مدیر و واحد («جزئیات ۱»، بندِ ۱۱): ساعات کاری (فقط تجاری)، قوانین، پست‌ها — همان ترتیبِ صفحه‌ی
 * ایجاد. کارت‌های هر بخش هم‌اندازه‌اند و متن و فایلِ کامل با کلیک، تمام‌صفحه باز می‌شود (`EntryReader`).
 */
function RulesBoard({ back }: { back?: string }) {
  useDocumentTitle('آیین‌نامه و مقررات')
  const list = useInfiniteList<RuleEntry, RulesPageData>(
    queryKeys.rules.board(),
    (page, signal) => fetchRules(page, signal),
    (row) => row.id,
  )
  const [reading, setReading] = useState<Reading | null>(null)
  const close = useCallback(() => setReading(null), [])
  const { first } = list
  const empty = first && !first.hours && first.rules.length === 0 && list.rows.length === 0

  return (
    <div className="flex flex-col gap-8">
      <PageHeader
        title="آیین‌نامه و مقررات"
        text="قوانین و خبرهای مشترک همه‌ی اعضای مجتمع."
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

      {first && first.rules.length > 0 && <Rules rules={first.rules} onRead={setReading} />}

      {list.rows.length > 0 && (
        <section aria-labelledby="posts-heading" className="flex flex-col gap-3">
          <Heading id="posts-heading" icon={Newspaper} text="پست‌ها" />
          <PostCarousel
            posts={list.rows}
            total={list.total}
            sentinel={list.sentinel}
            onRead={setReading}
          />
        </section>
      )}

      <EntryReader reading={reading} onClose={close} />
    </div>
  )
}

function Rules({ rules, onRead }: { rules: RuleEntry[]; onRead: (reading: Reading) => void }) {
  const [all, setAll] = useState(false)
  const more = rules.slice(RULES_SHOWN)
  const grid = 'grid gap-4 md:grid-cols-2 xl:grid-cols-3'

  return (
    <section aria-labelledby="rules-heading" className="flex flex-col">
      <Heading id="rules-heading" icon={Scale} text="قوانین" />
      <ol className={`mt-3 ${grid}`}>
        {rules.slice(0, RULES_SHOWN).map((rule, index) => (
          <Billboard key={rule.id} rule={rule} index={index} onRead={onRead} />
        ))}
      </ol>

      {more.length > 0 && (
        <>
          <motion.div
            id="more-rules"
            initial={false}
            animate={{ height: all ? 'auto' : 0, opacity: all ? 1 : 0 }}
            transition={{ duration: 0.45, ease: [0.22, 1, 0.36, 1] }}
            // بسته: نه دیده می‌شود، نه با Tab و صفحه‌خوان به آن می‌رسند
            inert={!all}
            className="overflow-hidden"
          >
            <ol start={RULES_SHOWN + 1} className={`pt-4 ${grid}`}>
              {more.map((rule, index) => (
                <Billboard key={rule.id} rule={rule} index={index + RULES_SHOWN} onRead={onRead} />
              ))}
            </ol>
          </motion.div>
          <div className="mt-6 flex items-center gap-4">
            <span
              aria-hidden="true"
              className="h-px flex-1"
              style={{ backgroundColor: 'var(--border-default)' }}
            />
            <button
              type="button"
              aria-expanded={all}
              aria-controls="more-rules"
              onClick={() => setAll((current) => !current)}
              className="flex min-h-11 items-center gap-2 rounded-full border px-5 py-2.5 text-small font-bold shadow-sm transition-colors hover:bg-(--surface-sunken)"
              style={{
                borderColor: 'var(--color-brand-500)',
                backgroundColor: 'var(--surface-base)',
                color: 'var(--color-brand-600)',
              }}
            >
              {all ? 'بستن قوانین بیشتر' : `نمایش ${formatNumber(more.length)} قانون دیگر`}
              <ChevronDown
                size={16}
                className={`transition-transform duration-300 ${all ? 'rotate-180' : ''}`}
              />
            </button>
            <span
              aria-hidden="true"
              className="h-px flex-1"
              style={{ backgroundColor: 'var(--border-default)' }}
            />
          </div>
        </>
      )}
    </section>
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

/** همه‌ی کارت‌ها هم‌اندازه‌اند؛ متنِ کامل و فایل‌ها با کلیک تمام‌صفحه */
function Billboard({
  rule,
  index,
  onRead,
}: {
  rule: RuleEntry
  index: number
  onRead: (reading: Reading) => void
}) {
  const tone = (index % BOARDS) + 1

  return (
    <motion.li
      initial={{ opacity: 0, y: 28 }}
      whileInView={{ opacity: 1, y: 0 }}
      viewport={{ once: true, margin: '-40px' }}
      transition={{ duration: 0.5, delay: (index % 3) * 0.08, ease: [0.22, 1, 0.36, 1] }}
      className={`card-lift scene scene-board-${tone} relative h-56 overflow-hidden rounded-3xl text-white shadow-lg`}
    >
      <span
        aria-hidden="true"
        className="absolute -left-10 -top-14 h-44 w-44 rounded-full bg-white/10"
      />
      <span
        aria-hidden="true"
        className="absolute bottom-0 left-4 text-[6.5rem] font-black leading-none text-white/10"
      >
        {formatNumber(index + 1)}
      </span>
      <button
        type="button"
        aria-haspopup="dialog"
        onClick={() => onRead({ entry: rule, tone, icon: Scale, kind: 'قانون' })}
        className="relative flex h-full w-full flex-col p-5 text-start"
      >
        <span aria-hidden="true" className="mb-3 h-1 w-12 shrink-0 rounded-full bg-white/70" />
        <span
          role="heading"
          aria-level={3}
          className="line-clamp-1 text-reading font-extrabold leading-8"
        >
          {rule.title}
        </span>
        <span className="mt-1.5 line-clamp-3 whitespace-pre-line text-body leading-7 text-white/90">
          {rule.body}
        </span>
        <span className="mt-auto flex items-center gap-3 pt-3 text-small font-bold text-white/85">
          <span className="flex items-center gap-1.5">
            <Maximize2 size={14} />
            نمایش کامل
          </span>
          {rule.files.length > 0 && (
            <span className="flex items-center gap-1 font-semibold">
              <Paperclip size={13} />
              {`${formatNumber(rule.files.length)} فایل`}
            </span>
          )}
        </span>
      </button>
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
