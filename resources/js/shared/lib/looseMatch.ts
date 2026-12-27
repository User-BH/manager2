/**
 * جست‌وجوی منعطف در فهرستی که در مرورگر است — همان قاعده‌ی `SearchTerm::loose` ِ سرور («جزئیات ۳»، بندهای ۱۱ و ۱۲): همزه،
 * «ی» و «ک» ِ عربی، رقمِ فارسی، نیم‌فاصله و فاصله فرقی نمی‌سازد و ترتیبِ واژه‌ها مهم نیست.
 */
const SAME: Record<string, string> = {
  أ: 'ا',
  إ: 'ا',
  آ: 'ا',
  ٱ: 'ا',
  ي: 'ی',
  ى: 'ی',
  ئ: 'ی',
  ؤ: 'و',
  ك: 'ک',
  ة: 'ه',
  ۀ: 'ه',
}

const PERSIAN = '۰۱۲۳۴۵۶۷۸۹'
const ARABIC = '٠١٢٣٤٥٦٧٨٩'

function plain(text: string): string {
  return text
    .toLowerCase()
    .replace(/[أإآٱيىئؤكةۀ]/g, (char) => SAME[char])
    .replace(/[۰-۹]/g, (digit) => String(PERSIAN.indexOf(digit)))
    .replace(/[٠-٩]/g, (digit) => String(ARABIC.indexOf(digit)))
    .replace(/[\u064B-\u065F\u0670\u0640\u200C\u200Eء]/g, '')
}

/** آیا همه‌ی واژه‌های عبارت در متن هستند؟ عبارتِ خالی با همه می‌خواند. */
export function looseMatch(text: string, query: string): boolean {
  const target = plain(text).replace(/\s+/g, '')
  return plain(query)
    .split(/\s+/)
    .every((word) => target.includes(word))
}
