import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

/**
 * پیشنهادِ نصب روی خرید و پرداخت پنهان است (`app.css`). این نشان در خودِ صفحه‌ها می‌ماند؛ بی آن کارتِ شناور دوباره دکمه‌ی
 * پرداخت را می‌پوشاند و چون به زمان‌بندی وابسته است، فقط گاهی دیده می‌شود. رفتارِ CSS را `install-prompt.spec.ts` می‌سنجد.
 */
describe('نشانِ جریانِ پول', () => {
  it.each([
    'resources/js/features/account/SubscriptionSettings.tsx',
    'resources/js/features/registrant/NewComplexWizard.tsx',
    'resources/js/features/billing/my-bills/PayBillPage.tsx',
    'resources/js/features/billing/my-bills/OpenBills.tsx',
  ])('%s نشان را دارد', (file) => {
    expect(readFileSync(file, 'utf8')).toContain('data-money-flow')
  })

  it('قاعده‌ی پنهان‌کردن در app.css هست', () => {
    expect(readFileSync('resources/css/app.css', 'utf8')).toContain(
      "body:has([data-money-flow]) [data-testid='install-prompt']",
    )
    expect(readFileSync('resources/css/app.css', 'utf8')).toContain(
      "body:has(main form, [role='dialog'] form) [data-placement='dashboard']",
    )
  })
})
