import { useCallback, useEffect, useRef, useState } from 'react'
import { motion } from 'framer-motion'
import { ChevronDown, ChevronLeft, ChevronRight, FileText, Megaphone, Play } from 'lucide-react'
import { formatNumber } from '@/shared/lib/format'
import { FileGallery } from '../communityParts'
import type { RuleEntry } from './rulesData'
import './posts.css'

const TONES = 5

/**
 * پست‌ها، یکی در وسط و بقیه با ورق زدن از هر دو سو («جزئیات ۱»، بندِ ۱۱).
 *
 * ورق زدن همان اسکرولِ افقیِ خودِ مرورگر با چسبیدن به مرکز است، پس انگشت و ترک‌پد و صفحه‌خوان بی کدِ جدا کار می‌کنند؛ این‌جا
 * فقط کشیدن با موس، دکمه‌ها، کلیدهای جهت و مقدارِ `--away` برای پویانماییِ هر پست اضافه می‌شود.
 */
export function PostCarousel({
  posts,
  total,
  sentinel,
}: {
  posts: RuleEntry[]
  total: number
  sentinel: (element: HTMLElement | null) => void
}) {
  const track = useRef<HTMLUListElement>(null)
  const [active, setActive] = useState(0)

  const paint = useCallback(() => {
    const node = track.current
    if (!node) return
    const box = node.getBoundingClientRect()
    const middle = box.left + box.width / 2
    let nearest = 0
    let shortest = Infinity
    Array.from(node.children).forEach((child, index) => {
      const slide = child as HTMLElement
      // از `offset` نه `rect`: چرخش و کوچک شدنِ خودِ اسلاید در اندازه‌اش اثر دارد
      const center = box.left + slide.offsetLeft - node.scrollLeft + slide.offsetWidth / 2
      const away = slide.offsetWidth === 0 ? 0 : (center - middle) / slide.offsetWidth
      slide.style.setProperty('--away', String(Math.max(-1.5, Math.min(1.5, away)).toFixed(3)))
      if (Math.abs(away) < shortest) {
        shortest = Math.abs(away)
        nearest = index
      }
    })
    setActive(nearest)
  }, [])

  useEffect(() => {
    const node = track.current
    if (!node) return
    let frame = 0
    const onScroll = () => {
      cancelAnimationFrame(frame)
      frame = requestAnimationFrame(paint)
    }
    paint()
    node.addEventListener('scroll', onScroll, { passive: true })
    window.addEventListener('resize', onScroll)
    return () => {
      cancelAnimationFrame(frame)
      node.removeEventListener('scroll', onScroll)
      window.removeEventListener('resize', onScroll)
    }
  }, [paint, posts.length])

  const go = (index: number) => {
    const node = track.current
    const slide = node?.children[index] as HTMLElement | undefined
    if (!node || !slide) return
    node.scrollTo({
      left: slide.offsetLeft - (node.clientWidth - slide.offsetWidth) / 2,
      behavior: 'smooth',
    })
  }

  /* کشیدن با موس؛ لمس و قلم خودِ مرورگر است */
  const drag = useRef<{ x: number; left: number; moved: boolean } | null>(null)
  function onPointerDown(event: React.PointerEvent) {
    if (event.pointerType !== 'mouse' || event.button !== 0 || !track.current) return
    drag.current = { x: event.clientX, left: track.current.scrollLeft, moved: false }
  }
  function onPointerMove(event: React.PointerEvent) {
    const node = track.current
    if (!drag.current || !node) return
    const by = event.clientX - drag.current.x
    if (!drag.current.moved && Math.abs(by) < 6) return
    drag.current.moved = true
    node.dataset.dragging = ''
    node.scrollLeft = drag.current.left - by
  }
  function onPointerEnd() {
    const node = track.current
    if (!node || !drag.current) return
    delete node.dataset.dragging
    if (drag.current.moved) go(active)
    // کلیکِ پایانِ کشیدن کارت را باز نکند
    setTimeout(() => (drag.current = null), 0)
  }

  return (
    <div
      role="group"
      aria-roledescription="نوار پست‌ها"
      aria-label={`پست ${formatNumber(active + 1)} از ${formatNumber(total)}`}
      className="relative flex flex-col gap-4"
    >
      <ul
        ref={track}
        onPointerDown={onPointerDown}
        onPointerMove={onPointerMove}
        onPointerUp={onPointerEnd}
        onPointerLeave={onPointerEnd}
        onClickCapture={(event) => {
          if (drag.current?.moved) {
            event.preventDefault()
            event.stopPropagation()
          }
        }}
        onDragStart={(event) => event.preventDefault()}
        // حاشیه‌ی دو سو: پستِ اول و آخر هم به مرکز می‌رسند
        className="post-track relative flex items-start gap-3 overflow-x-auto px-[calc(50%-min(42%,13rem))] py-4 sm:gap-5"
      >
        {posts.map((post, index) => (
          <li
            key={post.id}
            // دو پست مانده به آخر، صفحه‌ی بعد گرفته می‌شود
            ref={index === Math.max(0, posts.length - 2) ? sentinel : undefined}
            className="post-slide w-[84%] max-w-[26rem] shrink-0"
          >
            <Post post={post} tone={(index % TONES) + 1} />
          </li>
        ))}
      </ul>

      {total > 1 && (
        <div className="flex items-center justify-center gap-4">
          <Turn label="پست قبلی" disabled={active === 0} onClick={() => go(active - 1)}>
            <ChevronRight size={20} />
          </Turn>
          <span
            aria-hidden="true"
            className="min-w-16 text-center text-small font-bold tabular-nums"
            style={{ color: 'var(--text-secondary)' }}
          >
            {`${formatNumber(active + 1)} از ${formatNumber(total)}`}
          </span>
          <Turn
            label="پست بعدی"
            disabled={active >= posts.length - 1}
            onClick={() => go(active + 1)}
          >
            <ChevronLeft size={20} />
          </Turn>
        </div>
      )}
    </div>
  )
}

function Turn({
  label,
  disabled,
  onClick,
  children,
}: {
  label: string
  disabled: boolean
  onClick: () => void
  children: React.ReactNode
}) {
  return (
    <button
      type="button"
      aria-label={label}
      disabled={disabled}
      onClick={onClick}
      className="flex h-11 w-11 items-center justify-center rounded-full border shadow-sm transition-opacity disabled:opacity-35"
      style={{
        borderColor: 'var(--border-default)',
        backgroundColor: 'var(--surface-base)',
        color: 'var(--text-primary)',
      }}
    >
      {children}
    </button>
  )
}

/** اندازه‌ی بسته‌ی همه‌ی پست‌ها یکی است: تصویر ۴ به ۳، عنوان یک خط و متن دو خط */
function Post({ post, tone }: { post: RuleEntry; tone: number }) {
  const [open, setOpen] = useState(false)
  const cover = post.files.find((file) => file.kind === 'image')
  const video = post.files.some((file) => file.kind === 'video')
  const Icon = video ? Play : post.files.length > 0 ? FileText : Megaphone

  return (
    <article
      className="overflow-hidden rounded-[1.75rem] border shadow-lg"
      style={{ borderColor: 'var(--border-subtle)', backgroundColor: 'var(--surface-base)' }}
    >
      <button
        type="button"
        aria-expanded={open}
        onClick={() => setOpen((current) => !current)}
        className="block w-full text-start"
      >
        <span className="flex items-center gap-3 px-4 py-3">
          <span
            aria-hidden="true"
            className={`scene scene-board-${tone} flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-white ring-2 ring-(--color-brand-500) ring-offset-2 ring-offset-(--surface-base)`}
          >
            <Megaphone size={17} />
          </span>
          <span className="min-w-0 flex-1">
            <span
              role="heading"
              aria-level={3}
              className={`block text-body font-extrabold ${open ? '' : 'truncate'}`}
              style={{ color: 'var(--text-primary)' }}
            >
              {post.title}
            </span>
            <span className="block text-tiny" style={{ color: 'var(--text-tertiary)' }}>
              {post.publishedAt}
            </span>
          </span>
        </span>

        <span className={`scene scene-board-${tone} relative block aspect-[4/3] overflow-hidden`}>
          {cover ? (
            <img
              src={cover.url}
              alt={cover.description ?? post.title}
              width={560}
              height={420}
              loading="lazy"
              draggable={false}
              className="h-full w-full object-cover"
            />
          ) : (
            <span
              aria-hidden="true"
              className="flex h-full w-full items-center justify-center text-white/85"
            >
              <Icon size={64} strokeWidth={1.3} />
            </span>
          )}
          {post.files.length > 1 && (
            <span className="absolute left-3 top-3 rounded-full bg-black/55 px-2.5 py-1 text-tiny font-bold text-white">
              {`${formatNumber(post.files.length)} فایل`}
            </span>
          )}
        </span>

        <span
          className={`block whitespace-pre-line px-4 pt-3 text-body leading-7 ${open ? '' : 'line-clamp-2 h-[4.25rem]'}`}
          style={{ color: 'var(--text-secondary)' }}
        >
          {post.body}
        </span>
        <span
          className="flex items-center gap-1 px-4 py-3 text-small font-bold"
          style={{ color: 'var(--color-brand-600)' }}
        >
          {open ? 'نمایش کمتر' : 'نمایش کامل'}
          <ChevronDown
            size={15}
            className={`transition-transform duration-300 ${open ? 'rotate-180' : ''}`}
          />
        </span>
      </button>

      <motion.div
        initial={false}
        animate={{ height: open && post.files.length > 0 ? 'auto' : 0 }}
        transition={{ duration: 0.4, ease: [0.22, 1, 0.36, 1] }}
        className="overflow-hidden"
      >
        {open && post.files.length > 0 && (
          <div className="px-4 pb-4">
            <FileGallery files={post.files} />
          </div>
        )}
      </motion.div>
    </article>
  )
}
