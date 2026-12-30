import { useDeferredValue, useState } from 'react'

/** جست‌وجو و فیلترِ ترکیب‌پذیرِ فهرستِ مجتمع‌ها، سمتِ سرور (۱۴/۹؛ سند ۱۳). تغییرِ هر کدام به صفحه‌ی اول برمی‌گردد. */
export function useComplexFilters(initialStatus: string, resetPage: () => void) {
  const [term, setTerm] = useState('')
  const [type, setType] = useState('')
  const [status, setStatus] = useState(initialStatus)
  const deferred = useDeferredValue(term)

  const bar = (
    <div className="flex flex-wrap gap-2 text-small">
      <input
        aria-label="جست‌وجوی مجتمع"
        placeholder="نام، شناسه، نام یا شماره‌ی مدیر"
        value={term}
        onChange={(e) => {
          setTerm(e.target.value)
          resetPage()
        }}
        className="field rounded-xl px-3 py-2"
      />
      <select
        aria-label="فیلتر نوع"
        value={type}
        onChange={(e) => {
          setType(e.target.value)
          resetPage()
        }}
        className="field rounded-xl px-3 py-2"
      >
        <option value="">همه‌ی نوع‌ها</option>
        <option value="residential">مسکونی</option>
        <option value="commercial">تجاری</option>
      </select>
      <select
        aria-label="فیلتر وضعیت"
        value={status}
        onChange={(e) => {
          setStatus(e.target.value)
          resetPage()
        }}
        className="field rounded-xl px-3 py-2"
      >
        <option value="">همه‌ی وضعیت‌ها</option>
        <option value="active">فعال</option>
        <option value="suspended">تعلیق‌شده</option>
        <option value="closed">حذف‌شده</option>
      </select>
    </div>
  )

  return { filters: `q=${encodeURIComponent(deferred)}&type=${type}&status=${status}`, bar }
}
