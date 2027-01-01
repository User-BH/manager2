import { useEffect, useState } from 'react'
import { useLocation, useNavigate, useSearchParams } from 'react-router-dom'

/** چند گامِ تاریخچه‌ی همین باکس پشتِ این صفحه است؛ در `location.state` می‌ماند، پس رفرش گمش نمی‌کند */
const DEPTH = 'shelfDepth'

const depthOf = (state: unknown) => {
  const value = (state as Record<string, unknown> | null)?.[DEPTH]
  return typeof value === 'number' ? value : 0
}

/**
 * تاریخچه‌ی مرورگر همان مسیرِ پوشه‌هاست («جزئیات ۸»، بندِ ۸): هر پوشه‌ی بازشده یک گام است و بالا رفتن — با آیکون، با نامِ پوشه در
 * مسیر یا با دکمه‌ی بازگشتِ گوشی — همان گام‌ها را برمی‌گردد، نه این‌که گامِ تازه بسازد. پس بازگشت اول تا «همه‌ی پوشه‌ها» می‌رود و
 * بعد از صفحه بیرون.
 *
 * @param path مسیرِ پوشه‌ی باز از ریشه، یا undefined تا پاسخِ سرور برسد
 */
export function useShelfTrail(folder: string, path: { id: number }[] | undefined) {
  const location = useLocation()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const depth = depthOf(location.state)
  // عمیق‌ترین گامی که هنوز جلوی ماست؛ با باز کردنِ پوشه‌ی تازه، مثلِ خودِ مرورگر، از نو
  const [deepest, setDeepest] = useState(depth)

  function visit(id: number | null, at: number, replace = false) {
    const next = new URLSearchParams(params)
    if (id === null) next.delete('folder')
    else next.set('folder', String(id))
    void navigate(
      { search: next.toString() },
      { replace, state: { ...(location.state as object | null), [DEPTH]: at } },
    )
  }

  /*
   * پوشه‌ای که با نشانیِ مستقیم باز شده (پیوندِ ذخیره‌شده) گامی پشتِ سرش ندارد و بازگشت یک‌باره از صفحه بیرون می‌رفت؛
   * پوشه‌های بالاسرش همین‌جا در تاریخچه گذاشته می‌شوند.
   */
  const ancestors = path?.map((step) => step.id).join(',')
  useEffect(() => {
    if (!folder || !ancestors || depth > 0) return
    visit(null, 0, true)
    ancestors.split(',').forEach((id, index) => visit(Number(id), index + 1))
    // فقط با رسیدنِ مسیر؛ `visit` در هر رندر تازه است
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [folder, ancestors, depth])

  /** از این‌جا چند پوشه بالاتر برو */
  function up(steps: number) {
    if (steps <= 0) return
    setDeepest((current) => Math.max(current, depth))
    void navigate(-Math.min(steps, depth))
  }

  return {
    open: (id: number) => {
      setDeepest(depth + 1)
      visit(id, depth + 1)
    },
    up,
    forward: () => void navigate(1),
    canGoBack: depth > 0,
    canGoForward: depth < deepest,
  }
}
