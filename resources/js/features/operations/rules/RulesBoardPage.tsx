import { motion } from 'framer-motion'
import { Clock, Newspaper, Scale } from 'lucide-react'
import { Card, ListEnd, PageHeader } from '@/shared/ui/Card'
import { EmptyState, ErrorState } from '@/shared/ui/PageState'
import { CardListSkeleton } from '@/shared/ui/Skeleton'
import { useDocumentTitle } from '@/shared/hooks'
import { useInfiniteList } from '@/shared/hooks/useInfiniteList'
import { formatNumber } from '@/shared/lib/format'
import { queryKeys } from '@/shared/lib/queryKeys'
import { useAuth } from '@/shared/stores/authStore'
import { FileGallery } from '../communityParts'
import { RulesHome } from '../SectionHomes'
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
 * تابلوی آیین‌نامه (۱۶/۱۰؛ سندهای مدیر و واحد): «قوانینِ مهم به‌صورتِ بیلبورد، خیلی شیک و با انیمیشن؛ زیرش تصاویر و پی‌دی‌اف با
 * قابلیتِ دانلود». انیمیشن‌ها از `MotionConfig reducedMotion="user"` ِ پوسته پیروی می‌کنند.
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
    <div className="flex flex-col gap-6">
      <PageHeader
        title="آیین‌نامه و مقررات"
        text="قرارهای مشترک ما برای زندگیِ آرام‌تر کنار هم."
        back={back}
      />

      {list.isLoading && <CardListSkeleton items={4} />}
      {list.error && <ErrorState error={list.error} onRetry={() => void list.refetch()} />}
      {empty && (
        <Card>
          <EmptyState message="هنوز آیین‌نامه‌ای نوشته نشده است." />
        </Card>
      )}

      {first && first.rules.length > 0 && (
        <section aria-labelledby="rules-heading" className="flex flex-col gap-3">
          <Heading id="rules-heading" icon={Scale} text="قوانین مهم" />
          <ol className="grid gap-4 md:grid-cols-2">
            {first.rules.map((rule, index) => (
              <Billboard key={rule.id} rule={rule} index={index} />
            ))}
          </ol>
        </section>
      )}

      {first?.hours && <HoursCard hours={first.hours} />}

      {list.rows.length > 0 && (
        <section aria-labelledby="posts-heading" className="flex flex-col gap-3">
          <Heading id="posts-heading" icon={Newspaper} text="پست‌ها" />
          {list.rows.map((post) => (
            <Card key={post.id} title={post.title} subtitle={post.publishedAt}>
              <div className="flex flex-col gap-4">
                {post.body && (
                  <p
                    className="whitespace-pre-line text-body leading-8"
                    style={{ color: 'var(--text-secondary)' }}
                  >
                    {post.body}
                  </p>
                )}
                <FileGallery files={post.files} />
              </div>
            </Card>
          ))}
          <ListEnd sentinel={list.sentinel} loading={list.isLoadingMore} />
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

function Billboard({ rule, index }: { rule: RuleEntry; index: number }) {
  return (
    <motion.li
      initial={{ opacity: 0, y: 36, scale: 0.96 }}
      whileInView={{ opacity: 1, y: 0, scale: 1 }}
      viewport={{ once: true, margin: '-40px' }}
      transition={{ duration: 0.55, delay: (index % 2) * 0.1, ease: [0.22, 1, 0.36, 1] }}
      whileHover={{ y: -4 }}
      className={`scene scene-board-${(index % BOARDS) + 1} relative flex flex-col overflow-hidden rounded-3xl p-6 text-white shadow-lg`}
    >
      <motion.span
        aria-hidden
        className="absolute -left-10 -top-14 h-44 w-44 rounded-full bg-white/10"
        animate={{ scale: [1, 1.18, 1], x: [0, 14, 0] }}
        transition={{ duration: 9, repeat: Infinity, ease: 'easeInOut', delay: index * 0.7 }}
      />
      <span
        aria-hidden
        className="absolute -bottom-6 left-4 text-[7rem] font-black leading-none text-white/10"
      >
        {formatNumber(index + 1)}
      </span>
      <motion.span
        aria-hidden
        className="mb-4 h-1 w-14 origin-right rounded-full bg-white/70"
        initial={{ scaleX: 0 }}
        whileInView={{ scaleX: 1 }}
        viewport={{ once: true }}
        transition={{ duration: 0.6, delay: 0.25 }}
      />
      <h3 className="relative text-reading font-extrabold leading-8">{rule.title}</h3>
      <p className="relative mt-2 whitespace-pre-line text-body leading-8 text-white/90">
        {rule.body}
      </p>
      {rule.files.length > 0 && (
        <div className="relative mt-5">
          <FileGallery files={rule.files} />
        </div>
      )}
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
            className="flex flex-col items-center gap-1 rounded-2xl border px-2 py-4 text-center"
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
              {day.from ? `${day.from} تا ${day.to}` : 'تعطیل'}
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
