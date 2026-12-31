import tour from '@/../content/pages/panel-tour.json'
import type { GalleryItem } from './images'

/**
 * «تور پنل»: تصویرِ واقعیِ صفحه‌های داشبورد (مرحلهٔ ۷ · فاز ۵؛ بازسازی در «جزئیات ۷»، بندِ ۹). از همین برنامه با دادهٔ ساختگی گرفته شده‌اند؛
 * پنجره‌ی ‎۷۲۰×۹۰۰، خروجیِ ‎۸۰۰×۱۰۰۰. متن در `resources/content/pages/panel-tour.json` تا Blade و نقشه‌ی سایت هم همان را بخوانند.
 */
export const panelTourItems: GalleryItem[] = tour.items.map(({ image, ...item }) => ({
  src: `/images/tour/${image}.webp`,
  ...item,
}))
