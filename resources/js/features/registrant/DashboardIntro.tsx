import { useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowLeft, Building2, Check, UserRound } from 'lucide-react'

/**
 * معرفیِ داشبوردهای مدیر و واحد در داشبوردِ ثبت‌نامِ اولیه (۱۴/۱۰؛ سندِ اولیه ۵ و ۶).
 *
 * تصویرِ پیش‌نمایش از داده‌ی نمایشیِ پروژه گرفته شده و نام و رقمِ واقعی ندارد. این بخش فقط معرفی است:
 * دسترسیِ واقعی را نقش، عضویت، زمینه و پلن در سرور تعیین می‌کند.
 *
 * ⚠️ کیفِ پول از ۲۰۲۶-۱۰-۳۱ برای همه برداشته شده و عمداً در فهرستِ واحد نیست. ویدئو طبقِ تصمیمِ د-۹ آخرِ پروژه
 * می‌آید؛ تا آن زمان کارت‌ها توضیحِ متنی دارند و پخش‌کننده‌ی بی‌منبع نمی‌گذاریم.
 */
const DASHBOARDS = {
  manager: {
    title: 'داشبوردِ مدیر',
    icon: Building2,
    preview: '/images/tour/preview-manager.webp',
    previewAlt: 'نمای داشبوردِ مدیر با داده‌ی نمایشی: درآمد، هزینه، صندوق و بدهیِ ساکنان',
    features: [
      'مدیریتِ مجتمع و واحدها',
      'مدیریتِ ساکنان و عضویت‌ها',
      'مدیریتِ قبوض، شارژ و پرداخت‌ها',
      'اطلاعیه‌ها و پیام‌رسان',
      'گزارش‌ها و امکاناتِ متناسب با پلن',
    ],
    cardImage: '/images/gallery-1.webp',
    cardAlt: 'نمای بیرونیِ یک ساختمانِ چندطبقه',
    cardTitle: 'برای مدیرانِ مجتمع',
    cardBody:
      'اگر ساختمان یا مجتمعی را اداره می‌کنید، کارهای مالی و ارتباط با ساکنان این‌جا یک‌جا است.',
    details:
      'مدیر با خریدِ پلن، مجتمعِ خودش را می‌سازد و واحدها و ساکنان را اضافه می‌کند. هر دوره قبض و شارژ صادر می‌کند، پرداخت‌ها را پی می‌گیرد و با اطلاعیه و پیام‌رسان با ساکنان در ارتباط است.',
    uses: [
      'صدورِ قبض و شارژ و پیگیریِ بدهی‌ها',
      'ثبتِ هزینه‌ها و دیدنِ وضعیتِ مالیِ مجتمع',
      'دعوتِ ساکنان و بررسیِ درخواست‌های عضویت',
      'اطلاع‌رسانی و گفت‌وگو با ساکنان',
    ],
  },
  unit: {
    title: 'داشبوردِ واحد',
    icon: UserRound,
    preview: '/images/tour/preview-unit.webp',
    previewAlt: 'نمای داشبوردِ واحد با داده‌ی نمایشی: بدهیِ فعلی و صورت‌حسابِ واحد',
    features: [
      'مشاهده‌ی اطلاعاتِ واحد و مجتمع',
      'مشاهده‌ی قبوض و وضعیتِ پرداخت',
      'دریافتِ اطلاعیه‌ها',
      'دسترسی به پیام‌رسان و بخش‌های مجاز',
    ],
    cardImage: '/images/gallery-5.webp',
    cardAlt: 'نشیمنِ روشن و دنجِ یک خانه',
    cardTitle: 'برای مالکان و مستأجران',
    cardBody: 'اگر ساکنِ یک واحد هستید، صورت‌حساب و خبرهای مجتمعتان همیشه در دسترس است.',
    details:
      'مالک یا مستأجر اشتراکی نمی‌خرد: وقتی مدیر او را به واحدش اضافه کند یا درخواستِ عضویتش را بپذیرد، این داشبورد باز می‌شود. از همان‌جا صورت‌حساب‌ها را می‌بیند و پرداخت می‌کند.',
    uses: [
      'دیدنِ بدهی و صورت‌حساب‌های واحد',
      'پرداختِ آنلاینِ قبض',
      'خواندنِ اطلاعیه‌های مجتمع',
      'گفت‌وگو با مدیر و همسایه‌ها',
    ],
  },
} as const

type DashboardKey = keyof typeof DASHBOARDS
const KEYS: DashboardKey[] = ['manager', 'unit']
const PANEL_ID = 'dashboard-explainer-panel'

function FeatureList({ items, label }: { items: readonly string[]; label: string }) {
  return (
    <ul className="flex flex-col gap-1.5 text-body" aria-label={label}>
      {items.map((line) => (
        <li
          key={line}
          className="flex items-start gap-2"
          style={{ color: 'var(--text-secondary)' }}
        >
          <Check size={15} className="mt-0.5 shrink-0" style={{ color: 'var(--state-success)' }} />
          {line}
        </li>
      ))}
    </ul>
  )
}

/** بخشِ اول: پیش‌نمایشِ تصویریِ هر دو داشبورد با خلاصه‌ی امکانات (سندِ اولیه ۵.۱ و ۵.۲) */
export function DashboardPreviews() {
  return (
    <section aria-labelledby="dashboard-previews" className="flex flex-col gap-3">
      <div>
        <h2
          id="dashboard-previews"
          className="text-sm font-bold"
          style={{ color: 'var(--text-primary)' }}
        >
          در ساکنا چه می‌بینید؟
        </h2>
        <p className="mt-1 text-small leading-6" style={{ color: 'var(--text-tertiary)' }}>
          تصویرها با داده‌ی نمایشی‌اند. دسترسیِ هر بخش به نقش، عضویت و پلنِ مجتمع بستگی دارد.
        </p>
      </div>
      <div className="grid gap-4 sm:grid-cols-2">
        {KEYS.map((key) => {
          const item = DASHBOARDS[key]
          return (
            <figure
              key={key}
              className="flex flex-col overflow-hidden rounded-2xl border"
              style={{
                borderColor: 'var(--border-default)',
                backgroundColor: 'var(--surface-base)',
              }}
            >
              <img
                src={item.preview}
                alt={item.previewAlt}
                width={960}
                height={540}
                loading="lazy"
                decoding="async"
                className="h-auto w-full border-b"
                style={{ borderColor: 'var(--border-subtle)' }}
              />
              <figcaption className="flex flex-col gap-2 p-4">
                <p className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
                  {item.title}
                </p>
                <FeatureList items={item.features} label={`امکاناتِ ${item.title}`} />
              </figcaption>
            </figure>
          )
        })}
      </div>
    </section>
  )
}

/**
 * بخشِ دوم: دو کارتِ توضیح (سندِ اولیه ۶). انتخاب فقط حالتِ همین بخش را عوض می‌کند: نه بارگذاریِ صفحه، نه درخواستِ
 * شبکه؛ کارتِ دیگر همیشه قابلِ انتخاب می‌ماند.
 */
export function DashboardExplainer() {
  const [selected, setSelected] = useState<DashboardKey | null>(null)
  const item = selected ? DASHBOARDS[selected] : null

  return (
    <section aria-labelledby="dashboard-explainer" className="flex flex-col gap-3">
      <h2
        id="dashboard-explainer"
        className="text-sm font-bold"
        style={{ color: 'var(--text-primary)' }}
      >
        کدام داشبورد برای شماست؟
      </h2>
      <div className="grid gap-4 sm:grid-cols-2">
        {KEYS.map((key) => {
          const card = DASHBOARDS[key]
          const active = selected === key
          return (
            <article
              key={key}
              className="flex flex-col overflow-hidden rounded-2xl border-2"
              style={{
                borderColor: active ? 'var(--color-brand-500)' : 'var(--border-default)',
                backgroundColor: 'var(--surface-base)',
              }}
            >
              <img
                src={card.cardImage}
                alt={card.cardAlt}
                width={800}
                height={1000}
                loading="lazy"
                decoding="async"
                className="h-44 w-full object-cover"
              />
              <div className="flex flex-1 flex-col gap-2 p-4">
                <h3 className="text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
                  {card.cardTitle}
                </h3>
                <p
                  className="flex-1 text-body leading-6"
                  style={{ color: 'var(--text-secondary)' }}
                >
                  {card.cardBody}
                </p>
                <button
                  type="button"
                  aria-pressed={active}
                  aria-controls={PANEL_ID}
                  aria-label={`مشاهده توضیحات ${card.title}`}
                  onClick={() => setSelected(key)}
                  className="mt-1 rounded-xl border px-4 py-2 text-body font-semibold"
                  style={{
                    borderColor: 'var(--color-brand-500)',
                    color: active ? 'white' : 'var(--color-brand-600)',
                    backgroundColor: active ? 'var(--color-brand-500)' : 'transparent',
                  }}
                >
                  مشاهده توضیحات
                </button>
              </div>
            </article>
          )
        })}
      </div>

      <div id={PANEL_ID} aria-live="polite">
        {item && (
          <div
            className="flex flex-col gap-3 rounded-2xl border p-4"
            style={{ borderColor: 'var(--border-default)', backgroundColor: 'var(--surface-base)' }}
          >
            <h3
              className="flex items-center gap-2 text-sm font-bold"
              style={{ color: 'var(--text-primary)' }}
            >
              <item.icon size={16} style={{ color: 'var(--color-brand-500)' }} aria-hidden="true" />
              {item.title}
            </h3>
            <p className="text-body leading-7" style={{ color: 'var(--text-secondary)' }}>
              {item.details}
            </p>
            <FeatureList items={item.uses} label={`کاربردهای ${item.title}`} />
            {selected === 'manager' && (
              <Link
                to="/create-complex"
                className="inline-flex items-center gap-1.5 text-small font-bold"
                style={{ color: 'var(--color-brand-500)' }}
              >
                مشاهده‌ی پلن‌ها و ساختِ مجتمع
                <ArrowLeft size={14} />
              </Link>
            )}
          </div>
        )}
      </div>
    </section>
  )
}
