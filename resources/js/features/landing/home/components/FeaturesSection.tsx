import { motion } from 'framer-motion'
import { features } from '@/features/landing/content/features'
import { RevealOnScroll } from './RevealOnScroll'

export default function FeaturesSection() {
  return (
    <section className="mx-auto max-w-6xl px-4 py-20 sm:px-6" dir="rtl">
      <RevealOnScroll className="mx-auto max-w-xl text-center">
        <h2
          className="text-2xl font-extrabold sm:text-3xl"
          style={{ color: 'var(--text-primary)' }}
        >
          هر چه برای مدیریت مجتمع لازم دارید
        </h2>
        <p className="mt-3 text-[14.5px] leading-7" style={{ color: 'var(--text-secondary)' }}>
          از قبض و پرداخت تا نگهبانی، قرارداد و رأی‌گیری؛ همه‌ی کارهای روزمره‌ی مجتمع مسکونی و تجاری
          در یک داشبورد
        </p>
      </RevealOnScroll>

      <div className="mt-14 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        {features.map((feature, index) => {
          const Icon = feature.icon
          return (
            <RevealOnScroll
              key={feature.title}
              delay={(index % 2) * 0.08}
              direction={index % 2 === 0 ? 'right' : 'left'}
            >
              <motion.div
                whileHover="hover"
                initial="rest"
                animate="rest"
                transition={{ duration: 0.45, ease: [0.22, 1, 0.36, 1] }}
                variants={{
                  rest: {
                    y: 0,
                    boxShadow: '0 1px 2px color-mix(in srgb, var(--text-primary) 4%, transparent)',
                  },
                  hover: {
                    y: -8,
                    boxShadow:
                      '0 24px 40px -12px color-mix(in srgb, var(--color-brand-600) 25%, transparent)',
                  },
                }}
                className="group relative overflow-hidden rounded-3xl border"
                style={{
                  borderColor: 'var(--border-subtle)',
                  backgroundColor: 'var(--surface-base)',
                }}
              >
                <div className="relative h-44 overflow-hidden">
                  {/* کارتِ تازه‌ای که هنوز تصویر ندارد: زمینه‌ی برندی با آیکونِ بزرگ */}
                  {feature.image ? (
                    <motion.img
                      src={feature.image}
                      alt={feature.alt ?? feature.title}
                      width={1200}
                      height={675}
                      loading="lazy"
                      decoding="async"
                      variants={{ rest: { scale: 1 }, hover: { scale: 1.08 } }}
                      transition={{ duration: 0.6, ease: [0.22, 1, 0.36, 1] }}
                      className="h-full w-full object-cover"
                    />
                  ) : (
                    <motion.div
                      variants={{ rest: { scale: 1 }, hover: { scale: 1.08 } }}
                      transition={{ duration: 0.6, ease: [0.22, 1, 0.36, 1] }}
                      className="flex h-full w-full items-center justify-center"
                      style={{
                        background:
                          'radial-gradient(120% 100% at 80% 0%, color-mix(in srgb, var(--color-brand-500) 26%, transparent), color-mix(in srgb, var(--color-brand-600) 8%, transparent) 70%)',
                      }}
                      aria-hidden
                    >
                      <Icon
                        size={72}
                        strokeWidth={1.2}
                        style={{
                          color: 'color-mix(in srgb, var(--color-brand-600) 42%, transparent)',
                        }}
                      />
                    </motion.div>
                  )}
                  <div
                    className="absolute inset-0"
                    style={{
                      background:
                        'linear-gradient(180deg, transparent 40%, color-mix(in srgb, var(--surface-base) 85%, transparent) 100%)',
                    }}
                  />
                  <motion.div
                    variants={{ rest: { scale: 1, rotate: 0 }, hover: { scale: 1.08, rotate: -4 } }}
                    transition={{ duration: 0.45, ease: [0.22, 1, 0.36, 1] }}
                    className="absolute bottom-3 right-3 flex h-11 w-11 items-center justify-center rounded-2xl text-white shadow-lg"
                    style={{ backgroundColor: 'var(--color-brand-500)' }}
                  >
                    <Icon size={20} />
                  </motion.div>
                </div>

                <div className="p-5">
                  <h3 className="text-[15px] font-bold" style={{ color: 'var(--text-primary)' }}>
                    {feature.title}
                  </h3>
                  {/* دوطرفه‌چین جز در کارتِ باریک — `features-text` در app.css (مرحلهٔ ۸ · فاز ۱) */}
                  <p
                    className="features-text mt-2 text-[13.5px] leading-6"
                    style={{ color: 'var(--text-secondary)' }}
                  >
                    {feature.description}
                  </p>
                </div>
              </motion.div>
            </RevealOnScroll>
          )
        })}
      </div>
    </section>
  )
}
